<?php

const REPORT_CATEGORIES = ['road', 'water', 'power', 'waste', 'lighting', 'others'];
const REPORT_STATUSES = ['pending', 'in_progress', 'resolved'];
const MAX_PHOTOS = 4;

function report_select()
{
    return 'SELECT r.id, r.ticket_id, r.user_id, r.ward_id, w.name AS ward, r.category, r.title, r.description,
                   r.location, r.status, r.resolution_summary, r.resolved_by, r.resolved_at,
                   r.created_at, r.updated_at,
                   CONCAT(u.first_name, " ", u.last_name) AS author_name, u.avatar_url AS author_avatar_url,
                   (SELECT COUNT(*) FROM report_upvotes v WHERE v.report_id = r.id) AS upvotes,
                   EXISTS (SELECT 1 FROM report_upvotes v WHERE v.report_id = r.id AND v.user_id = :viewer_vote) AS upvoted,
                   (SELECT COUNT(*) FROM comments c WHERE c.report_id = r.id) AS comment_count
            FROM reports r
            JOIN users u ON u.id = r.user_id
            JOIN wards w ON w.id = r.ward_id';
}

function shape_reports($rows)
{
    if (!$rows) return [];

    $ids = array_column($rows, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $photos = [];
    foreach (fetch_all("SELECT report_id, url FROM report_photos WHERE report_id IN ($placeholders) ORDER BY position", $ids) as $photo) {
        $photos[$photo['report_id']][] = $photo['url'];
    }

    return array_map(function ($row) use ($photos) {
        $row['upvotes'] = (int) $row['upvotes'];
        $row['upvoted'] = (bool) $row['upvoted'];
        $row['comment_count'] = (int) $row['comment_count'];
        $row['resolved_at'] = iso($row['resolved_at']);
        $row['created_at'] = iso($row['created_at']);
        $row['updated_at'] = iso($row['updated_at']);
        $row['photos'] = $photos[$row['id']] ?? [];
        return $row;
    }, $rows);
}

function find_report($id, $viewerId)
{
    $rows = fetch_all(report_select() . ' WHERE r.id = :id', ['id' => $id, 'viewer_vote' => $viewerId]);
    $reports = shape_reports($rows);
    return $reports ? $reports[0] : null;
}

function reports_index()
{
    $userId = require_auth();
    $scope = param('scope', 'ward');
    $params = ['viewer_vote' => $userId, 'viewer_scope' => $userId];
    $where = [];

    if ($scope === 'mine') {
        $where[] = 'r.user_id = :viewer_scope';
    } else {
        $where[] = 'r.ward_id = (SELECT ward_id FROM users WHERE id = :viewer_scope)';
    }

    $status = param('status');
    if ($status !== '' && $status !== 'all') {
        $where[] = 'r.status = :status';
        $params['status'] = one_of($status, REPORT_STATUSES, 'That status filter is not valid.');
    }

    $category = param('category');
    if ($category !== '' && $category !== 'all') {
        $where[] = 'r.category = :category';
        $params['category'] = one_of($category, REPORT_CATEGORIES, 'That category filter is not valid.');
    }

    $term = param('q');
    if ($term !== '') {
        $where[] = 'CONCAT_WS(" ", r.title, r.location, r.ticket_id, r.category) LIKE :term';
        $params['term'] = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_substr($term, 0, 80)) . '%';
    }

    $limit = min(100, max(1, (int) param('limit', 100)));

    $sql = report_select() . ' WHERE ' . implode(' AND ', $where) . " ORDER BY r.created_at DESC LIMIT $limit";

    json_response(['reports' => shape_reports(fetch_all($sql, $params))]);
}

function reports_stats()
{
    $userId = require_auth();

    $mine = fetch_one(
        "SELECT
            SUM(status = 'pending') AS pending,
            SUM(status = 'in_progress') AS in_progress,
            SUM(status = 'resolved') AS resolved,
            COUNT(*) AS total
         FROM reports WHERE user_id = ?",
        [$userId],
    );

    $ward = fetch_value(
        'SELECT COUNT(*) FROM reports WHERE ward_id = (SELECT ward_id FROM users WHERE id = ?)',
        [$userId],
    );

    json_response([
        'pending' => (int) $mine['pending'],
        'in_progress' => (int) $mine['in_progress'],
        'resolved' => (int) $mine['resolved'],
        'total' => (int) $mine['total'],
        'ward' => (int) $ward,
    ]);
}

function reports_show($id)
{
    $userId = require_auth();
    $report = find_report($id, $userId);
    if (!$report) fail('This report is no longer available.', 404);

    json_response(['report' => $report]);
}

function next_ticket_id()
{
    $highest = fetch_value(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(ticket_id, 4) AS UNSIGNED)), 1000) FROM reports FOR UPDATE",
    );

    return 'CK-' . ((int) $highest + 1);
}

function reports_store()
{
    $userId = require_auth();
    $user = fetch_one('SELECT ward_id FROM users WHERE id = ?', [$userId]);
    $ward = fetch_one('SELECT id, name, center_lat, center_lng FROM wards WHERE id = ?', [$user['ward_id']]);
    if (!$ward) fail('Your account is not attached to a ward.', 422);

    $category = one_of(input('category'), REPORT_CATEGORIES, 'Choose what you are reporting.');
    $title = required(input('title'), 'Give your report a short title.', 80);
    if (mb_strlen($title) < 6) fail('The title is too short to be useful to an officer.', 422);
    $description = required(input('description'), 'Describe the issue so officers can act on it.', 500);
    $location = required(input('location'), 'Add the location of the issue.', 200);

    $photos = input_list('photos');
    if (count($photos) > MAX_PHOTOS) fail('You can attach up to four photos.', 422);
    $stored = array_map(fn($photo) => store_image($photo), $photos);

    // There is no map in this version. The typed address is what officers work
    // from; the ward centre only fills the coordinate columns the table needs.
    $latitude = $ward['center_lat'];
    $longitude = $ward['center_lng'];

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $ticketId = next_ticket_id();

        query(
            'INSERT INTO reports (ticket_id, user_id, ward_id, category, title, description, location, latitude, longitude)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ticketId, $userId, $ward['id'], $category, $title, $description, $location, $latitude, $longitude],
        );

        $reportId = (int) $pdo->lastInsertId();

        foreach ($stored as $position => $url) {
            query('INSERT INTO report_photos (report_id, url, position) VALUES (?, ?, ?)', [$reportId, $url, $position]);
        }

        add_notification(
            $userId,
            'report',
            $reportId,
            "$ticketId submitted",
            "Your report has been sent to {$ward['name']}. You will be notified when it is picked up.",
        );

        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        foreach ($stored as $url) delete_upload($url);
        throw $error;
    }

    json_response(['report' => find_report($reportId, $userId)], 201);
}

function reports_upvote($id)
{
    $userId = require_auth();
    if (!fetch_value('SELECT id FROM reports WHERE id = ?', [$id])) {
        fail('This report is no longer available.', 404);
    }

    $voted = fetch_value('SELECT 1 FROM report_upvotes WHERE report_id = ? AND user_id = ?', [$id, $userId]);

    if ($voted) {
        query('DELETE FROM report_upvotes WHERE report_id = ? AND user_id = ?', [$id, $userId]);
    } else {
        query('INSERT INTO report_upvotes (report_id, user_id) VALUES (?, ?)', [$id, $userId]);
    }

    json_response([
        'upvoted' => !$voted,
        'upvotes' => (int) fetch_value('SELECT COUNT(*) FROM report_upvotes WHERE report_id = ?', [$id]),
    ]);
}

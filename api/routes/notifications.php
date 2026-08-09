<?php

function add_notification($userId, $type, $reportId, $title, $body)
{
    query(
        'INSERT INTO notifications (user_id, type, report_id, title, body) VALUES (?, ?, ?, ?, ?)',
        [$userId, $type, $reportId, mb_substr($title, 0, 160), mb_substr($body, 0, 400)],
    );
}

function fetch_notifications($userId)
{
    $rows = fetch_all(
        'SELECT id, user_id, type, report_id, title, body, is_read, created_at
         FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC',
        [$userId],
    );

    return array_map(function ($row) {
        $row['report_id'] = $row['report_id'] === null ? null : (int) $row['report_id'];
        $row['read'] = (bool) $row['is_read'];
        unset($row['is_read']);
        $row['created_at'] = iso($row['created_at']);
        return $row;
    }, $rows);
}

function notifications_index()
{
    $userId = require_auth();
    $notifications = fetch_notifications($userId);
    $unread = count(array_filter($notifications, fn($n) => !$n['read']));

    json_response(['notifications' => $notifications, 'unread' => $unread]);
}

function notifications_read()
{
    $userId = require_auth();
    query('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$userId]);

    json_response(['notifications' => fetch_notifications($userId), 'unread' => 0]);
}

function notifications_clear()
{
    $userId = require_auth();
    query('DELETE FROM notifications WHERE user_id = ?', [$userId]);

    json_response(['notifications' => [], 'unread' => 0]);
}

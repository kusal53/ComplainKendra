<?php

function settings_show()
{
    $userId = require_auth();
    json_response(['settings' => settings_record($userId)]);
}

function settings_update()
{
    $userId = require_auth();
    $body = request_body();
    $columns = [];
    $values = [];

    foreach (['push_notifications', 'email_updates', 'sms_alerts'] as $toggle) {
        if (array_key_exists($toggle, $body)) {
            $columns[] = "$toggle = ?";
            $values[] = $body[$toggle] ? 1 : 0;
        }
    }

    if (!$columns) fail('There is nothing to update.', 422);

    settings_record($userId);
    $values[] = $userId;
    query('UPDATE user_settings SET ' . implode(', ', $columns) . ' WHERE user_id = ?', $values);

    json_response(['settings' => settings_record($userId)]);
}

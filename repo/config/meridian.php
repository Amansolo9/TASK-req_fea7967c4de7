<?php

return [
    'offline' => env('OFFLINE_MODE', true),

    'auth' => [
        'token_ttl_minutes' => (int) env('AUTH_TOKEN_TTL_MINUTES', 720),
        'lockout_threshold' => (int) env('AUTH_LOCKOUT_THRESHOLD', 10),
        'lockout_window_minutes' => (int) env('AUTH_LOCKOUT_WINDOW_MINUTES', 15),
        'password_min_length' => (int) env('AUTH_PASSWORD_MIN_LENGTH', 12),
    ],

    'behavior' => [
        'dedupe_window_seconds' => (int) env('BEHAVIOR_DEDUPE_WINDOW_SECONDS', 5),
        'decay_halflife_days' => (int) env('BEHAVIOR_DECAY_HALFLIFE_DAYS', 30),
        'event_types' => ['browse', 'search', 'click', 'favorite', 'rate', 'comment'],
        'tag_weight' => 1.0,
        'event_weights' => [
            'browse' => 0.2,
            'search' => 0.3,
            'click' => 0.5,
            'favorite' => 1.0,
            'rate' => 0.8,
            'comment' => 0.7,
        ],
    ],

    'notifications' => [
        'recipient_cap' => (int) env('NOTIFICATION_RECIPIENT_CAP', 10000),
        'frequency_per_hour' => (int) env('NOTIFICATION_FREQUENCY_PER_HOUR', 3),
    ],

    'discipline' => [
        'default_expiration_days' => (int) env('DISCIPLINE_DEFAULT_EXPIRATION_DAYS', 365),
    ],

    'results' => [
        'observed_future_grace_seconds' => (int) env('RESULT_OBSERVED_FUTURE_GRACE_SECONDS', 300),
        'outlier_z_threshold' => (float) env('RESULT_OUTLIER_Z_THRESHOLD', 3.0),
    ],

    'service_accounts' => [
        'default_throttle' => (int) env('SERVICE_ACCOUNT_DEFAULT_THROTTLE', 60),
        'credential_key' => env('SERVICE_ACCOUNT_CREDENTIAL_KEY'),
    ],

    'catalog' => [
        'audio_quality' => ['MP3_320', 'FLAC_16_44', 'FLAC_24_96'],
        'cover_art_max_bytes' => 5 * 1024 * 1024,
        'tag_max_count' => 20,
        'tag_min_chars' => 2,
        'tag_max_chars' => 24,
    ],

    'logging' => [
        'mask_key' => env('LOG_MASK_KEY'),
        // Sensitive identifiers masked in structured logs and exports.
        // Keep DB columns themselves intact — masking only affects serialized output.
        'masked_fields' => [
            // credentials & secrets
            'email', 'password', 'password_hash', 'token_ref',
            'credential_ref_encrypted', 'access_token', 'secret',
            // user/subject identifiers
            'username', 'user_id', 'subject_user_id', 'recipient_user_id',
            'actor_id', 'reviewer_id', 'created_by', 'initiated_by', 'owner_id',
            'subject_id', 'subject_ref_id', 'leader_profile_id',
            'evaluation_cycle_id', 'service_account_id',
        ],
    ],

    'backups' => [
        'target_path' => env('BACKUP_TARGET_PATH', storage_path('app/backups')),
    ],
];

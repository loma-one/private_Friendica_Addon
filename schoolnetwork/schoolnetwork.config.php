<?php
/**
 * SPDX-FileCopyrightText: 2026
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

return [
    'schoolnetwork' => [
        'enabled' => false,

        'cron_guard' => true,

        'enforce' => [
            'system.block_public=1',
            'system.block_local_dir=1',
            'system.local_search=1',
            'system.display_local_media=0',
            'system.newuser_private=1',
            'system.invitation_only=1',
        ],

        'notify_admin' => true,
    ],
];

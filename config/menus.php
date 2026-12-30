<?php
// config/menus.php

return


    [
        'main_menu' => [
            [
                'title' => 'Beranda',
                'icon' => 'ki-filled ki-element-11',
                'permission' => null,
                'route' => 'index',
                'pathUrl' => ['/', 'dashboard']
            ],
            // [
            //     'header' => 'Musyrif',
            //     'permission' => ['evaluation-create'],
            // ],
            [
                'title' => 'Tahsin Tilawah',
                'icon' => 'ki-filled ki-book',
                'permission' => ['evaluation-create'],
                'route' => 'forms.create.tahsin-tilawah',
                'pathUrl' => ['forms/tahsin-tilawah*']
            ],
            [
                'title' => 'Absen',
                'icon' => 'ki-filled ki-calendar-tick',
                'permission' => ['attendance-submit'],
                'route' => 'absen.index',
                'pathUrl' => ['absen']
            ],
            [
                'title' => 'Rekap Absen',
                'icon' => 'ki-filled ki-calendar-2',
                'permission' => ['attendance-report'],
                'route' => 'attendance.report',
                'pathUrl' => ['attendance/report*']
            ],
            [
                'title' => 'Halaqoh & Jadwal',
                'icon' => 'ki-filled ki-people',
                'permission' => ['attendance-manage'],
                'route' => 'attendance.halaqohs.index',
                'pathUrl' => ['attendance/halaqohs*']
            ],
            // [
            //     'header' => 'Administrator',
            //     'permission' => ['location-read','user-read','role-read','permission-read'],
            // ],
            [
                'title' => 'Lokasi',
                'icon' => 'ki-filled ki-geolocation',
                'permission' => ['location-read'],
                'route' => 'location.index',
                'pathUrl' => ['location*']
            ],
            [
                'title' => 'User',
                'icon' => 'ki-filled ki-security-user',
                'permission' => ['user-read'],
                'route' => 'users.index',
                'pathUrl' => ['user*']
            ],
            [
                'title' => 'Roles & Permissions',
                'icon' => 'ki-filled ki-bank',
                'permission' => [ 'role-read', 'permission-read', 'permission-group-read'],
                'route' => null,
                'pathUrl' => [ 'roles*', 'permission*'],
                'children' => [

                    [
                        'title' => 'Roles',
                        'route' => 'roles.index',
                        'permission' => ['role-read'],
                        'pathUrl' => ['roles*'],
                    ],
                    [
                        'title' => 'Hak Akses',
                        'route' => null,
                        'permission' => ['permission-read', 'permission-group-read'],
                        'pathUrl' => ['permission*'],
                        'children' => [
                            [
                                'title' => 'Grup Hak Akses',
                                'route' => 'permission-groups.index',
                                'pathUrl' => ['permission-groups*'],
                                'permission' => ['permission-group-read'],
                            ],
                            [
                                'title' => 'Hak Akses',
                                'route' => 'permissions.index',
                                'pathUrl' => ['permissions*'],
                                'permission' => ['permission-read'],
                            ],
                        ],
                    ],
                ],
            ]
        ]
    ];

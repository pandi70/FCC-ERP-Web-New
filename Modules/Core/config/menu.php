<?php

return [
    [
        'title' => 'Masters',
        'items' => [
            ['label' => 'Lookup Lists', 'icon' => 'fa-solid fa-list-ul', 'route' => 'core.lookups.index', 'permission' => 'core.lookups.manage'],
        ],
    ],
    [
        'title' => 'Administration',
        'items' => [
            ['label' => 'Users', 'icon' => 'fa-solid fa-users', 'route' => 'core.users.index', 'permission' => 'core.users.manage'],
            ['label' => 'Roles', 'icon' => 'fa-solid fa-user-shield', 'route' => 'core.roles.index', 'permission' => 'core.roles.manage'],
        ],
    ],
];

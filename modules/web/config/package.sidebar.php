<?php

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020, 2021 Felix Huber
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Web\Enums\WebPermission;

return [
    'home' => [
        [
            'name' => 'Home',
            'route' => 'home',
            'icon' => 'HomeIcon',
        ],
    ],
    'character' => [
        [
            'name' => 'Assets',
            'route' => 'character.assets',
            'icon' => 'ArchiveBoxIcon',
        ],
        [
            'name' => 'Contacts',
            'route' => 'character.contacts',
            'icon' => 'UsersIcon',
        ],
        [
            'name' => 'Wallets',
            'route' => 'character.wallets',
            'icon' => 'BanknotesIcon',
        ],
        [
            'name' => 'Contracts',
            'route' => 'character.contracts',
            'icon' => 'PencilSquareIcon',
        ],
        [
            'name' => 'Skills',
            'route' => 'character.skills',
            'icon' => 'AcademicCapIcon',
        ],
        [
            'name' => 'Mails',
            'route' => 'character.mails',
            'icon' => 'InboxIcon',
        ],
    ],
    'corporation' => [
        [
            'name' => 'Wallets',
            'permission' => config('eveapi.permissions.'.WalletJournal::class),
            'character_role' => 'Accountant|Junior_Accountant',
            'route' => 'corporation.wallet',
            'icon' => 'BanknotesIcon',
        ],
        [
            'name' => 'Member Tracking',
            'permission' => WebPermission::ViewMemberTracking->value,
            'character_role' => 'director',
            'route' => 'corporation.member_tracking',
            'icon' => 'CheckBadgeIcon',
        ],
        // Member Compliance moved to Personnel → Observation; Recruitment moved to Personnel → Reviews.
    ],
    // Applicant-facing front door — browsing/applying to open postings. Visible to every user.
    'Careers' => [
        [
            'name' => 'Job Portal',
            'route' => 'recruitment.portal',
            'icon' => 'BriefcaseIcon',
        ],
    ],
    // The HR view of the whole employee lifecycle — recruit, review, observe. Director-gated.
    'Personnel' => [
        [
            // Reviewer inbox — applications waiting at a stage this user's control group handles.
            'name' => 'Reviews',
            'permission' => EveapiPermission::ReviewApplications->value,
            'character_role' => 'director',
            'route' => 'recruitment.reviews',
            'icon' => 'InboxStackIcon',
        ],
        [
            // HR/recruiter workspace — open/close postings and configure review stages.
            'name' => 'Manage Recruitment',
            'permission' => EveapiPermission::ManageRecruitment->value,
            'character_role' => 'director',
            'route' => 'recruitment.manage',
            'icon' => 'ClipboardDocumentListIcon',
        ],
        [
            // Observation during employment — compliance + activity + lifecycle status of corp members.
            'name' => 'Observation',
            'permission' => WebPermission::ViewMemberCompliance->value,
            'character_role' => 'director',
            'route' => 'employment.observe',
            'icon' => 'EyeIcon',
        ],
    ],
    'Access Control' => [
        [
            'name' => 'Control Groups',
            // Admins manage groups without necessarily holding the view permission; moderators are
            // additionally surfaced by the Access Control category's role-moderator special case.
            'permission' => WebPermission::ViewAccessControl->value.'|'.AuthPermission::AdministrateAccessControlGroups->value,
            'route' => 'acl.hub',
            'icon' => 'UserGroupIcon',
        ],
    ],
    'settings' => [
        [
            'name' => 'Server Settings',
            'permission' => AuthPermission::Superuser->value,
            'route' => 'server.settings',
            'icon' => 'CogIcon',
        ],
        [
            'name' => 'Manual Locations',
            'permission' => WebPermission::ManageManualLocations->value,
            'route' => 'manage.manual_locations',
            'icon' => 'MapIcon',
        ],
        [
            'name' => 'Server Performance',
            'permission' => AuthPermission::Superuser->value,
            'route' => 'performance.index',
            'icon' => 'FireIcon',
        ],
    ],
];

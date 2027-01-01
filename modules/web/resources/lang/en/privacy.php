<?php

return [
    'summary' => 'Seatplus is built with privacy in mind and gives operators the technical means for a GDPR-compliant operation.',
    'highlights' => [
        'identity' => 'Seatplus does not ask for an email address, a real name or a password. You log in with EVE Online.',
        'access' => 'Access is based on roles (RBAC) and limited to single corporations, alliances and characters.',
        'scopes' => 'The operator decides which ESI scopes are needed, and CCP asks you before it grants them.',
        'tokens' => 'Your EVE tokens are stored encrypted.',
        'services' => 'Seatplus uses no analytics or advertising services.',
        'hosting' => 'Every instance is hosted by its operator. The Seatplus project receives no data from it.',
        'erasure' => 'If you ask the operator, your data can be erased selectively.',
    ],
    'sections' => [
        'account' => [
            'title' => 'Your account',
            'text' => 'Seatplus stores the ID and the name of each character you log in with, which characters belong to the same account, a hash from CCP that changes when a character moves to another EVE account, your language, your roles, the granted ESI scopes and the encrypted EVE token.',
        ],
        'characters' => [
            'title' => 'Data of your characters',
            'text' => 'Depending on the scopes you granted, Seatplus imports assets and their locations, contacts, contracts, wallet, skills and skill queue, corporation roles, and EVE mails with their full text. This data can also name other players, for example the sender of a mail. Public data, such as the corporation history, is imported too.',
        ],
        'corporations' => [
            'title' => 'Data of corporations',
            'text' => 'With the token of an authorised member, Seatplus imports data of a corporation: wallets, contacts, and the member tracking. The member tracking contains the last login and logout, the location and the ship of every member, also of members who never used Seatplus. Directors see the same data in the game.',
        ],
        'purposes' => [
            'title' => 'What the data is used for',
            'text' => 'The data is used to manage corporations and alliances, to control access, to check that members granted the required scopes, and for recruitment.',
        ],
        'access' => [
            'title' => 'Who can see the data',
            'text' => "You see the data of your own characters. Others see data if a role in Seatplus or an in-game corporation role allows it.\nRecruiters see the characters of an open application. If you apply with your whole account, they can also use Seatplus in your name while the application is open.\nSuperusers see everything and can use Seatplus in the name of every user.",
        ],
        'recruitment' => [
            'title' => 'Recruitment',
            'text' => 'Seatplus stores applications, the comments and decisions of recruiters, and the time of your membership. These records stay after the decision.',
        ],
        'recipients' => [
            'title' => 'Who receives data',
            'text' => 'CCP, the company behind EVE Online, handles the login and answers the requests for EVE data. Your browser loads portraits and logos from images.evetech.net, a server of CCP, which receives your IP address. The operator names further recipients, such as the hosting provider.',
        ],
        'storage' => [
            'title' => 'How long the data stays',
            'text' => "Most data has no expiry date. If you revoke the access at CCP, Seatplus can no longer import data of this character, but the data that it already has stays.\nIf the operator erases your data, backups contain it until they are removed.\nStored data belongs to the character. If a character moves to another EVE account, its new owner can log in and see the data.",
        ],
        'browser' => [
            'title' => 'Cookies and logs',
            'text' => 'Seatplus sets only cookies that it needs: for the session, for the protection of forms, and to keep you logged in. Your browser also stores display settings, such as the dark mode. Server logs can contain IP addresses, character IDs and character names.',
        ],
        'plugins' => [
            'title' => 'Plugins',
            'text' => 'The operator can install plugins that process more data. The operator describes them.',
        ],
        'rights' => [
            'title' => 'Your rights',
            'text' => 'If the GDPR applies, you can ask the operator for access to your data, for its correction, erasure, restriction or transfer, and you can object to its use. You can also complain to a data protection authority.',
        ],
    ],
    'suggested_text' => <<<'TEXT'
        Please check these default values of a Seatplus installation, and replace the text in brackets.

        Legal basis: [for example legitimate interests, and which ones]
        Hosting: [provider and country]
        Further recipients and transfers outside the EU: [none, or which ones]
        Data protection authority: [name]

        Backups: every update creates a full backup of the database. New installations remove backups after 90 days. Older installations keep them until the operator sets a limit.
        Server logs: the logs are limited by size, not by time (5 files of 10 MB for each container).
        Cookies: the session ends after 120 minutes without activity. The cookie that keeps you logged in is valid for 400 days.
        TEXT,
];

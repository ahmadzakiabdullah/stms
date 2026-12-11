<?php

/*
| Certificate wording. Labels live here, not in code, so another tournament
| can change them without a release. Each label has a Malay and an English form.
*/
return [
    // Places that earn an achievement certificate when a session's template does not say.
    'default_achievement_ranks' => [1, 2, 3],

    // Largest number of certificates in one PDF download, to keep a request within IIS limits.
    'max_per_pdf' => 100,

    // Public self-service lookups allowed per minute from one IP address.
    'lookup_per_minute' => 10,

    // Minutes a download link from the public lookup stays valid.
    'download_link_minutes' => 30,

    'rank_labels' => [
        1 => ['ms' => 'Johan', 'en' => 'Champion'],
        2 => ['ms' => 'Naib Johan', 'en' => 'Runner-up'],
        3 => ['ms' => 'Tempat Ketiga', 'en' => 'Third Place'],
        4 => ['ms' => 'Tempat Keempat', 'en' => 'Fourth Place'],
    ],

    'role_labels' => [
        'manager' => ['ms' => 'Pengurus Pasukan', 'en' => 'Team Manager'],
        'assistant_manager' => ['ms' => 'Penolong Pengurus Pasukan', 'en' => 'Assistant Team Manager'],
        'coach' => ['ms' => 'Jurulatih', 'en' => 'Coach'],
        'physio' => ['ms' => 'Fisioterapi', 'en' => 'Physiotherapist'],
        'athlete_male' => ['ms' => 'Atlet', 'en' => 'Athlete'],
        'athlete_female' => ['ms' => 'Atlet', 'en' => 'Athlete'],
    ],

    'titles' => [
        'participation' => ['ms' => 'Sijil Penyertaan', 'en' => 'Certificate of Participation'],
        'achievement' => ['ms' => 'Sijil Pencapaian', 'en' => 'Certificate of Achievement'],
    ],
];

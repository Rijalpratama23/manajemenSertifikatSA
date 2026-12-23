<?php

return [
    'grades' => [
        'A' => 'Sangat Baik (91–100)',
        'B' => 'Baik (81–90)',
        'C' => 'Cukup (71–80)',
        'D' => 'Kurang (61–70)',
    ],
    'templates' => [
        'design_basic' => [
            'title' => 'Desain Grafis Basic',
            'criteria' => [
                'prinsip_dasar_desain' => 'Mengaplikasikan Prinsip Dasar Desain',
                'prinsip_komunikasi' => 'Menerapkan Prinsip Dasar Komunikasi',
                'design_brief' => 'Menerapkan Desain Brief',
                'software_desain' => 'Mengoperasikan Perangkat Lunak Desain',
                'karya_desain' => 'Menciptakan Karya Desain',
                'prinsip_dasar_desain_ulang' => 'Mengaplikasikan Prinsip Dasar Desain',
            ],
        ],
        'design_advance' => [
            'title' => 'Desain Grafis Advance',
            'criteria' => [
                'prinsip_dasar_desain' => 'Mengaplikasikan Prinsip Dasar Desain',
                'design_brief' => 'Menerapkan Design Brief',
                'software_desain' => 'Mengoperasikan Perangkat Lunak Desain',
                'karya_desain' => 'Menciptakan Karya Desain',
                'strategi_desain' => 'Menetapkan Strategi Desain',
                'konsep_desain' => 'Menetapkan Konsep Desain',
                'presentasi_karya' => 'Mempresentasikan Karya Desain',
                'prinsip_dasar_desain_ulang' => 'Mengaplikasikan Prinsip Dasar Desain',
            ],
        ],
        'web_programming_1' => [
            'title' => 'Web Programming 1',
            'criteria' => [
                'html' => 'Pemahaman Pemrograman HTML',
                'css' => 'Pemahaman Pemrograman CSS',
                'algoritma' => 'Penggunaan Struktur Algoritma Pemrograman',
                'problem_solving' => 'Problem Solving',
                'logic_thinking' => 'Logic Thinking',
            ],
        ],
        'web_programming_2' => [
            'title' => 'Web Programming 2',
            'criteria' => [
                'user_interface' => 'Mengimplementasikan User Interface',
                'pemrograman_terstruktur' => 'Mengimplementasikan Pemrograman Terstruktur',
                'php' => 'Pemahaman Penggunaan PHP',
                'library' => 'Menggunakan Library atau Komponen Pre-existing',
                'problem_solving' => 'Problem Solving',
            ],
        ],
        'web_programming_advance' => [
            'title' => 'Web Programming Advance',
            'criteria' => [
                'user_interface' => 'Mengimplementasikan User Interface',
                'pemrograman_terstruktur' => 'Mengimplementasikan Pemrograman Terstruktur',
                'framework' => 'Mengimplementasikan Penggunaan Framework',
                'php' => 'Pemahaman Penggunaan PHP',
                'library' => 'Menggunakan Library atau Komponen Pre-existing',
                'problem_solving' => 'Problem Solving',
            ],
        ],
        'beginner_1' => [
            'title' => 'Beginner 1',
            'criteria' => [
                'building' => 'Building',
                'imagination' => 'Imagination',
                'creativity' => 'Creativity',
                'logic_thinking' => 'Logic Thinking',
            ],
        ],
        'beginner_2' => [
            'title' => 'Beginner 2',
            'criteria' => [
                'building' => 'Building',
                'basic_programming_logic' => 'Basic Programming Logic',
                'imagination' => 'Imagination',
                'creativity' => 'Creativity',
            ],
        ],
        'basic_1' => [
            'title' => 'Basic 1',
            'criteria' => [
                'building' => 'Building',
                'imagination' => 'Imagination',
                'creativity' => 'Creativity',
                'logic_thinking' => 'Logic Thinking',
            ],
        ],
        'basic_2' => [
            'title' => 'Basic 2',
            'criteria' => [
                'building' => 'Building',
                'basic_programming_logic' => 'Basic Programming Logic',
                'creativity' => 'Creativity',
                'logic_thinking' => 'Logic Thinking',
            ],
        ],
        'robotics_advanced' => [
            'title' => 'Basic 3 / Intermediate / Advance',
            'criteria' => [
                'wiring' => 'Wiring',
                'programming' => 'Programming',
                'creativity' => 'Creativity',
                'logic_thinking' => 'Logic Thinking',
                'problem_solving' => 'Problem Solving',
                'presentation_project' => 'Presentation Project',
            ],
        ],
        'coding_kidz' => [
            'title' => 'Coding Kidz Jr / Coding Kidz Edu',
            'criteria' => [
                'programming' => 'Programming',
                'imagination' => 'Imagination',
                'creativity' => 'Creativity',
                'logic_thinking' => 'Logic Thinking',
                'problem_solving' => 'Problem Solving',
            ],
        ],
        'microsoft_office' => [
            'title' => 'Microsoft Office',
            'criteria' => [
                'word_processing' => 'Menggunakan Perangkat Lunak Pengolah Kata Tingkat Dasar',
                'spreadsheet' => 'Menggunakan Perangkat Lunak Lembar Sebar (Spreadsheet) Tingkat Dasar',
                'presentation_software' => 'Menggunakan Perangkat Lunak Presentasi Tingkat Dasar',
                'peripherals' => 'Menggunakan Peralatan Peripheral',
                'operating_system' => 'Menggunakan Sistem Operasi',
            ],
        ],
    ],
    'levels' => [
        'Basic Desain Grafis' => 'design_basic',
        'Advance Desain Grafis' => 'design_advance',
        'Web Programming 1' => 'web_programming_1',
        'Basic WP' => 'web_programming_1',
        'Web Programming 2' => 'web_programming_2',
        'Intermediate WP' => 'web_programming_2',
        'Web Programming Advance' => 'web_programming_advance',
        'Advance WP' => 'web_programming_advance',
        'Beginner 1' => 'beginner_1',
        'Beginner 2' => 'beginner_2',
        'Basic 1' => 'basic_1',
        'Basic 2' => 'basic_2',
        'Basic 3' => 'robotics_advanced',
        'Intermediate' => 'robotics_advanced',
        'Intermediate Robot' => 'robotics_advanced',
        'Advance' => 'robotics_advanced',
        'Advance Robot' => 'robotics_advanced',
        'Coding Kidz Jr' => 'coding_kidz',
        'Coding Kidz Edu' => 'coding_kidz',
        'Coding JR' => 'coding_kidz',
        'Microsoft Office' => 'microsoft_office',
    ],
];

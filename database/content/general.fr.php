<?php

/* general.php in French: a draft, like site.fr.php, until a fluent reader has checked it (DECISIONS 143). */

return [
    'common' => [
        'nav' => [
            ['href' => '/how-it-works', 'label' => 'Comment ça marche'],
            ['href' => '/parents', 'label' => 'Pour les parents'],
        ],
        'footer_about' => 'Organisé par {organisation}.',
        'footer_place' => '{venue}',
        'footer_cta.title' => 'Apportez votre idée.',
        'state_department_alt' => '',
    ],

    'home' => [
        'title' => 'Une idée ? *Construis-la.*',
        'intro' => '{name} est un défi organisé par {organisation}. Rejoins une équipe, choisis un problème qui compte pour toi, construis quelque chose qui montre ton idée en action et présente-la au jury.',
        'stats' => [
            ['big' => '{date_short}', 'small' => 'De {start_time} à {end_time}'],
            ['big' => '{hall}', 'small' => 'Le lieu'],
            ['big' => '{team_max}', 'small' => 'Personnes par équipe, au plus'],
            ['big' => '1 présentation', 'small' => 'Pour montrer ton idée au jury'],
        ],
        'colours' => [],
        'streams_title' => 'Du problème à la présentation',
        'streams' => [
            ['tag' => 'Décider', 'title' => 'Choisir un problème', 'image' => 'img02', 'alt' => 'Des mains posent des notes de couleur sur des pages imprimées', 'text' => 'Mettez-vous d’accord sur un problème que vous avez vraiment vu, qui il touche et ce qui l’améliorerait.'],
            ['tag' => 'Construire', 'title' => 'Montrer l’idée en action', 'image' => 'img03', 'alt' => 'Des élèves discutent autour d’un ordinateur', 'text' => 'Construisez un prototype avec votre équipe et un mentor, puis préparez-vous à l’expliquer.'],
        ],
        'morning_eyebrow' => 'Le jour même',
        'morning_title' => 'De l’accueil aux présentations',
        'morning' => [
            ['title' => '{check_in_time} · Accueil', 'text' => 'Tu reçois ton code (comme T-0042) et un pass avec un code QR.'],
            ['title' => '{start_time} · Rencontre ton équipe', 'text' => 'Tu rejoins ton équipe et tes mentors, et tu découvres le défi.'],
            ['title' => 'Choisir un problème', 'text' => 'Décidez ensemble de ce que vous voulez améliorer, et pour qui.'],
            ['title' => 'Construire', 'text' => 'Faites un prototype qui montre votre idée en action. Les mentors vous aident.'],
            ['title' => 'Présenter', 'text' => 'Les équipes présentent au jury. Fin à {end_time}.'],
        ],
        'ideas' => [],
        'parents_points' => [
            'Aucun mineur ne participe avant l’accord d’un parent, d’un tuteur ou de son école',
            'Aucun groupe de discussion entre adultes et enfants',
            'Les adultes sont formés, et seul le responsable de la protection des enfants voit les noms',
        ],
    ],

    'how' => [
        'title' => 'Une équipe. Une idée. Ta voix.',
        'intro' => 'Apporte ce que tu sais et ce que tu veux changer. Les mentors aident pour le reste.',
        'hero_alt' => 'Une salle pleine d’équipes autour de tables rondes avec des ordinateurs, des mentors passant de l’une à l’autre',
        'steps_title' => 'La journée en six étapes',
        'steps' => [
            ['title' => 'Accueil', 'text' => 'À partir de {check_in_time}. Tu reçois ton code (comme T-0042) et un pass.'],
            ['title' => 'Rencontre ton équipe', 'text' => 'À {start_time}, tu rejoins ton équipe et tes mentors. Puis vous découvrez le défi.'],
            ['title' => 'Choisir un problème', 'text' => 'Choisissez un problème que vous avez vraiment vu. Qui touche-t-il, et quand ?'],
            ['title' => 'Construire un prototype', 'text' => 'Faites quelque chose qui montre votre idée en action. Il n’a pas besoin d’être fini.'],
            ['title' => 'Se préparer', 'text' => 'Mettez votre idée dans une courte présentation et entraînez-vous à la raconter.'],
            ['title' => 'Présenter', 'text' => 'Présentez au jury et répondez à ses questions. Fin à {end_time}.'],
        ],
        'protect_title' => '',
        'protect_intro' => '',
        'clauses' => [],
        'participate_title' => 'Construire quelque chose à essayer',
        'participate_alt' => 'Des élèves en réunion, l’un note des idées sur une tablette',
        'participate_text' => [
            'Votre prototype montre votre idée en action : ce qu’elle fait, pour qui, et ce qui change pour ces personnes.',
            'Faites-le essayer à quelqu’un hors de l’équipe. Ce qu’il ne comprend pas est ce qu’il faut améliorer.',
        ],
        'team_text' => 'Des équipes de {team_max} personnes au plus décident ensemble. Les mentors guident les questions ; les idées et les choix sont ceux de l’équipe.',
        'team_chips' => ['{team_max} personnes au plus', 'Mentors'],
        'judges' => [],
        'after_text' => 'Votre travail est crédité au nom de l’équipe, jamais au nom d’un enfant. {organisation} garde les idées et les résultats des équipes, sans aucun nom.',
        'after_alt' => 'Une équipe sur scène, tout le monde sourit',
    ],

    'parents' => [
        'title' => 'En sécurité et encadré, et vous donnez d’abord votre accord',
        'intro' => 'Le {date_short}, {organisation} organise {name}. Voici ce qu’il faut savoir avant de donner votre accord.',
        'hero_alt' => 'Un bénévole accueille un parent et un jeune',
        'safe' => [
            ['icon' => 'shield', 'title' => 'Votre accord d’abord', 'text' => '{organisation} demande l’autorisation à l’inscription de votre enfant. L’équipe la vérifie avant sa participation.'],
            ['icon' => 'eye-off', 'title' => 'Des codes, pas des noms', 'text' => 'Votre enfant apparaît sous un code sur chaque écran partagé. Seul le responsable de la protection des enfants voit les noms.'],
            ['icon' => 'users', 'title' => 'Uniquement des adultes formés', 'text' => 'Les mentors acceptent une formation à la protection des enfants et un code de conduite. Les adultes n’envoient jamais de messages aux jeunes.'],
            ['icon' => 'phone', 'title' => 'Quelqu’un à qui parler', 'text' => 'Toute inquiétude est transmise au responsable de la protection des enfants. Les contacts des organisateurs sont sur cette page.'],
        ],
        'data_deletion' => 'Toutes les données personnelles sont supprimées le {deletion_date}, conformément aux recommandations du Commissaire à la protection des données sur les données des enfants.',
        'day' => [
            ['when' => '{check_in_time}', 'what' => 'Accueil : votre enfant reçoit un code et un pass'],
            ['when' => '{start_time}–{end_time}', 'what' => 'Le hackathon ({hall})'],
        ],
        'day_note' => '',
        'faq' => [
            ['q' => 'Mon enfant doit-il savoir coder ?', 'a' => 'Non. Les mentors aident, et chaque talent a sa place dans une équipe.'],
            ['q' => 'Avec qui mon enfant va-t-il travailler ?', 'a' => 'Une équipe de {team_max} personnes au plus et un ou plusieurs mentors. Les mentors guident les questions ; l’équipe décide.'],
            ['q' => 'Comment mon enfant s’inscrit-il ?', 'a' => 'Auprès de {organisation}, qui demande aussi l’autorisation.'],
        ],
    ],

    'register' => [
        'eyebrow' => '{date_day}',
        'data_note' => 'Nous ne recueillons que ce qui est nécessaire pour la journée, et le supprimons le {deletion_date}.',
        'safe' => ['Un parent ou un tuteur donne d’abord son accord.', 'Aucun groupe de discussion avec les enfants.', 'Seul le responsable de la protection des enfants voit les noms.'],
        'side_alt' => 'Des jeunes en classe participent sur grand écran',
    ],

    'privacy' => [
        'sections.0.text.0' => '{name} est organisé par {organisation}.',
        'sections.5.items.2' => '{organisation} et ses partenaires reçoivent un résumé sans aucun nom : des chiffres, les idées et présentations des équipes, les totaux des votes et les moyennes des avis.',
        'sections.6.text.0' => 'Toutes les données personnelles sont supprimées le {deletion_date}, conformément aux recommandations du Commissaire à la protection des données sur les données des enfants. Les sauvegardes chiffrées qui les contiennent sont supprimées en même temps, ou dans les 14 jours sur un site partagé par plusieurs organisations.',
    ],
];

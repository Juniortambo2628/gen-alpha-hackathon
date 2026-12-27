<?php

/* general.php in Kiswahili: a draft, like site.sw.php, until a fluent reader has checked it (DECISIONS 143). */

return [
    'common' => [
        'nav' => [
            ['href' => '/how-it-works', 'label' => 'Jinsi inavyofanya kazi'],
            ['href' => '/parents', 'label' => 'Kwa wazazi'],
        ],
        'footer_about' => 'Inaendeshwa na {organisation}.',
        'footer_place' => '{venue}',
        'footer_cta.title' => 'Leta wazo lako.',
        'state_department_alt' => '',
    ],

    'home' => [
        'title' => 'Una wazo? *Lijenge.*',
        'intro' => '{name} ni changamoto inayoendeshwa na {organisation}. Jiunge na timu, chagua tatizo linalokugusa, jenga kitu kinachoonyesha wazo lako likifanya kazi, na uliwasilishe kwa majaji.',
        'stats' => [
            ['big' => '{date_short}', 'small' => '{start_time} hadi {end_time}'],
            ['big' => '{hall}', 'small' => 'Mahali'],
            ['big' => '{team_max}', 'small' => 'Watu katika timu, idadi ya juu'],
            ['big' => 'Wasilisho 1', 'small' => 'Kuwaonyesha majaji wazo lako'],
        ],
        'colours' => [],
        'streams_title' => 'Kutoka tatizo hadi wasilisho',
        'streams' => [
            ['tag' => 'Amua', 'title' => 'Chagua tatizo', 'image' => 'img02', 'alt' => 'Mikono ikiweka vibandiko vya rangi kwenye kurasa', 'text' => 'Kubalianeni kuhusu tatizo mlilowahi kuliona, linamgusa nani, na nini kitaliboresha.'],
            ['tag' => 'Jenga', 'title' => 'Onyesha wazo lako likifanya kazi', 'image' => 'img03', 'alt' => 'Wanafunzi wakizungumza karibu na kompyuta', 'text' => 'Jenga mfano pamoja na timu yako na mshauri, kisha jiandae kuueleza.'],
        ],
        'morning_eyebrow' => 'Siku yenyewe',
        'morning_title' => 'Kutoka mapokezi hadi mawasilisho',
        'morning' => [
            ['title' => '{check_in_time} · Fika mapokezi', 'text' => 'Unapewa namba yako (kama T-0042) na kadi ya pasi yenye msimbo wa QR.'],
            ['title' => '{start_time} · Kutana na timu yako', 'text' => 'Unajiunga na timu yako na washauri wako, na kusikia changamoto.'],
            ['title' => 'Chagua tatizo', 'text' => 'Amueni pamoja mnachotaka kurekebisha, na kwa ajili ya nani.'],
            ['title' => 'Lijenge', 'text' => 'Tengeneza mfano unaoonyesha wazo lako likifanya kazi. Washauri wanasaidia.'],
            ['title' => 'Wasilisha', 'text' => 'Timu zinawasilisha kwa majaji. Inamalizika {end_time}.'],
        ],
        'ideas' => [],
        'parents_points' => [
            'Hakuna aliye chini ya miaka 18 anayeshiriki kabla ya mzazi, mlezi au shule yake kukubali',
            'Hakuna vikundi vya mazungumzo kati ya watu wazima na watoto',
            'Watu wazima wanapewa maelekezo, na Kiongozi wa Ulinzi wa Watoto pekee ndiye anayeona majina',
        ],
    ],

    'how' => [
        'title' => 'Timu moja. Wazo moja. Sauti yako.',
        'intro' => 'Leta unachokijua na unachotaka kubadilisha. Washauri watasaidia kwa mengine.',
        'hero_alt' => 'Ukumbi uliojaa timu kwenye meza za duara zenye kompyuta, washauri wakizunguka kati yao',
        'steps_title' => 'Siku kwa hatua sita',
        'steps' => [
            ['title' => 'Fika mapokezi', 'text' => 'Kuanzia {check_in_time}. Unapewa namba yako (kama T-0042) na kadi ya pasi.'],
            ['title' => 'Kutana na timu yako', 'text' => 'Saa {start_time} unajiunga na timu yako na washauri wako. Kisha unasikia changamoto.'],
            ['title' => 'Chagua tatizo', 'text' => 'Chagua tatizo ulilowahi kuliona. Linamgusa nani, na lini?'],
            ['title' => 'Jenga mfano', 'text' => 'Tengeneza kitu kinachoonyesha wazo lako likifanya kazi. Si lazima kiwe kimekamilika.'],
            ['title' => 'Jiandae', 'text' => 'Weka wazo lako kwenye wasilisho fupi na ufanye mazoezi ya kulieleza.'],
            ['title' => 'Wasilisha', 'text' => 'Wasilisha kwa majaji na ujibu maswali yao. Inamalizika {end_time}.'],
        ],
        'protect_title' => '',
        'protect_intro' => '',
        'clauses' => [],
        'participate_title' => 'Jenga kitu ambacho watu wanaweza kukijaribu',
        'participate_alt' => 'Wanafunzi kwenye mkutano, mmoja akiandika mawazo kwenye kompyuta kibao',
        'participate_text' => [
            'Mfano wako unaonyesha wazo lako likifanya kazi: linafanya nini, ni la nani, na nini kinabadilika kwao.',
            'Mpe mtu asiye wa timu yako aujaribu. Asichokielewa ndicho cha kurekebisha.',
        ],
        'team_text' => 'Timu za hadi watu {team_max} huamua pamoja. Washauri wanaongoza maswali; mawazo na machaguo ni ya timu.',
        'team_chips' => ['Hadi watu {team_max}', 'Washauri'],
        'judges' => [],
        'after_text' => 'Kazi yenu inatambuliwa kwa jina la timu, kamwe si kwa jina la mtoto. {organisation} inahifadhi mawazo na matokeo ya timu bila majina yoyote ndani yake.',
        'after_alt' => 'Timu jukwaani, kila mtu akitabasamu',
    ],

    'parents' => [
        'title' => 'Salama na yenye usimamizi, na wewe unakubali kwanza',
        'intro' => 'Tarehe {date_short}, {organisation} inaendesha {name}. Haya ndiyo unayohitaji kujua kabla ya kukubali.',
        'hero_alt' => 'Mfanyakazi wa kujitolea akimkaribisha mzazi na kijana',
        'safe' => [
            ['icon' => 'shield', 'title' => 'Wewe unakubali kwanza', 'text' => '{organisation} inaomba idhini kijana wako anapojisajili. Wafanyakazi wanaikagua kabla kijana wako hajashiriki.'],
            ['icon' => 'eye-off', 'title' => 'Namba, si majina', 'text' => 'Kijana wako anaonekana kwa namba kwenye kila skrini ya pamoja. Kiongozi wa Ulinzi wa Watoto pekee ndiye anayeona majina.'],
            ['icon' => 'users', 'title' => 'Watu wazima waliopewa maelekezo tu', 'text' => 'Washauri wanakubali maelekezo ya ulinzi wa watoto na kanuni za maadili. Watu wazima hawawatumii vijana ujumbe kamwe.'],
            ['icon' => 'phone', 'title' => 'Mtu wa kumuuliza', 'text' => 'Wasiwasi wowote unapelekwa kwa Kiongozi wa Ulinzi wa Watoto. Unaweza kuwasiliana na waandaaji kwa anwani zilizo kwenye ukurasa huu.'],
        ],
        'data_deletion' => 'Taarifa zote binafsi zinafutwa tarehe {deletion_date}, kulingana na mwongozo wa Kamishna wa Ulinzi wa Data kuhusu data za watoto.',
        'day' => [
            ['when' => '{check_in_time}', 'what' => 'Mapokezi: kijana wako anapewa namba na kadi ya pasi'],
            ['when' => '{start_time}–{end_time}', 'what' => 'Hackathon ({hall})'],
        ],
        'day_note' => '',
        'faq' => [
            ['q' => 'Je, kijana wangu anahitaji kujua kuandika programu?', 'a' => 'Hapana. Washauri wanasaidia, na kila aina ya ujuzi ina nafasi katika timu.'],
            ['q' => 'Kijana wangu atafanya kazi na nani?', 'a' => 'Timu ya hadi watu {team_max} na mshauri mmoja au zaidi. Washauri wanaongoza maswali; timu inaamua.'],
            ['q' => 'Kijana wangu anajisajili vipi?', 'a' => 'Kupitia {organisation}, ambayo pia inaomba idhini.'],
        ],
    ],

    'register' => [
        'eyebrow' => '{date_day}',
        'data_note' => 'Tunakusanya tu kinachohitajika kwa siku hiyo, na tunakifuta tarehe {deletion_date}.',
        'safe' => ['Mzazi au mlezi anakubali kwanza.', 'Hakuna vikundi vya mazungumzo na watoto.', 'Kiongozi wa Ulinzi wa Watoto pekee ndiye anayeona majina.'],
        'side_alt' => 'Vijana darasani wakijiunga kupitia skrini kubwa',
    ],

    'privacy' => [
        'sections.0.text.0' => '{name} inaendeshwa na {organisation}.',
        'sections.5.items.2' => '{organisation} na washirika wake wanapokea muhtasari usio na majina: idadi, mawazo na mawasilisho ya timu, jumla ya kura na wastani wa maoni.',
        'sections.6.text.0' => 'Taarifa zote binafsi zinafutwa tarehe {deletion_date}, kulingana na mwongozo wa Kamishna wa Ulinzi wa Data kuhusu data za watoto. Nakala rudufu zilizosimbwa zinazozihifadhi zinafutwa wakati huo huo, au ndani ya siku 14 kwenye tovuti inayotumiwa na mashirika kadhaa.',
    ],
];

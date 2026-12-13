<?php
include("config.php");

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

mysqli_set_charset($conn, "utf8mb4");

$AO_PAGE = 'web-academic-overview.php';
$AO_UPLOAD_DIR = dirname(__DIR__) . '/uploads/academic-overview/';
$AO_UPLOAD_WEB = 'uploads/academic-overview/';
$AO_LEVELS = ['undergraduate' => 'Undergraduate', 'graduate' => 'Graduate'];
$AO_PAGES = ['undergraduate-programs.php', 'graduate-programs.php', 'academic-area.php', 'admission.php', 'tuition-fee.php',
             'scholarship.php', 'campus-life.php', 'department-cse.php', 'department-swe.php', 'department-ds.php', 'department-eee.php',
             'department-bba.php', 'department-economics.php', 'department-english.php', 'department-law.php'];

/* Default content */
$AO_TEXT_TYPE = ['intro_title' => 'line', 'intro_desc' => 'text', 'ug_title' => 'line', 'ug_desc' => 'text', 'ug_btn' => 'line', 'gr_title' => 'line', 'gr_desc' => 'text', 'gr_btn' => 'line', 'tour_title' => 'line', 'tour_desc' => 'text', 'tour_btn' => 'line'];
$AO_DEFAULT_TEXT = [
    'intro_title' => ['en' => 'Academic Overview', 'bn' => 'একাডেমিক পরিচিতি', 'fr' => 'Aperçu académique', 'es' => 'Panorama académico', 'ru' => 'Академический обзор'],
    'intro_desc' => ['en' => 'This distinguished university of arts, sciences and professional studies is noted for exceptional program offerings and an interdisciplinary approach to learning, while also providing students with a diverse, high-quality student, faculty and staff population.', 'bn' => 'কলা, বিজ্ঞান ও পেশাগত শিক্ষার এই স্বনামধন্য বিশ্ববিদ্যালয়টি অসাধারণ প্রোগ্রাম এবং আন্তঃবিভাগীয় শিক্ষাপদ্ধতির জন্য সুপরিচিত। পাশাপাশি এখানে শিক্ষার্থীরা পায় বৈচিত্র্যময় ও উচ্চমানের শিক্ষার্থী, শিক্ষক ও কর্মকর্তাদের একটি সমৃদ্ধ পরিবেশ।', 'fr' => 'Cette université réputée en arts, sciences et études professionnelles se distingue par des programmes d\'exception et une approche interdisciplinaire de l\'apprentissage, tout en offrant à ses étudiants une communauté diversifiée et de grande qualité d\'étudiants, d\'enseignants et de personnel.', 'es' => 'Esta distinguida universidad de artes, ciencias y estudios profesionales destaca por su excepcional oferta de programas y su enfoque interdisciplinario del aprendizaje, y ofrece a sus estudiantes una comunidad diversa y de alta calidad de estudiantes, profesores y personal.', 'ru' => 'Этот известный университет искусств, наук и профессионального образования славится исключительными программами и междисциплинарным подходом к обучению, а также предлагает студентам разнообразное и высококвалифицированное сообщество студентов, преподавателей и сотрудников.'],
    'ug_title' => ['en' => 'Undergraduate Education', 'bn' => 'স্নাতক শিক্ষা', 'fr' => 'Formation de premier cycle', 'es' => 'Educación de pregrado', 'ru' => 'Программы бакалавриата'],
    'ug_desc' => ['en' => 'Nexora Undergrad is your guide to undergraduate academics and opportunities run by the Vice Provost for Undergraduate Education.', 'bn' => 'Nexora Undergrad হলো স্নাতক পর্যায়ের পড়াশোনা ও সুযোগ-সুবিধা সম্পর্কে আপনার নির্দেশিকা, যা পরিচালনা করেন স্নাতক শিক্ষা বিষয়ক ভাইস প্রভোস্ট।', 'fr' => 'Nexora Undergrad est votre guide des études et des opportunités de premier cycle, géré par le vice-recteur à la formation de premier cycle.', 'es' => 'Nexora Undergrad es tu guía sobre los estudios y las oportunidades de pregrado, gestionada por el Vicerrectorado de Educación de Pregrado.', 'ru' => 'Nexora Undergrad — ваш путеводитель по учёбе и возможностям бакалавриата, который ведёт проректор по программам бакалавриата.'],
    'ug_btn' => ['en' => 'View All Program', 'bn' => 'সব প্রোগ্রাম দেখুন', 'fr' => 'Voir tous les programmes', 'es' => 'Ver todos los programas', 'ru' => 'Все программы'],
    'gr_title' => ['en' => 'Graduate Education', 'bn' => 'স্নাতকোত্তর শিক্ষা', 'fr' => 'Formation de cycles supérieurs', 'es' => 'Educación de posgrado', 'ru' => 'Программы магистратуры'],
    'gr_desc' => ['en' => 'The VPGE office works collaboratively across the University to ensure that every graduate student has the best possible education.', 'bn' => 'VPGE অফিস পুরো বিশ্ববিদ্যালয়ের সঙ্গে সমন্বয় করে কাজ করে, যাতে প্রত্যেক স্নাতকোত্তর শিক্ষার্থী সর্বোত্তম শিক্ষা পায়।', 'fr' => 'Le bureau du VPGE collabore avec l\'ensemble de l\'université afin que chaque étudiant des cycles supérieurs bénéficie de la meilleure formation possible.', 'es' => 'La oficina del VPGE trabaja en colaboración con toda la universidad para garantizar que cada estudiante de posgrado reciba la mejor educación posible.', 'ru' => 'Офис VPGE работает совместно со всеми подразделениями университета, чтобы каждый магистрант получал наилучшее образование.'],
    'gr_btn' => ['en' => 'View All Program', 'bn' => 'সব প্রোগ্রাম দেখুন', 'fr' => 'Voir tous les programmes', 'es' => 'Ver todos los programas', 'ru' => 'Все программы'],
    'tour_title' => ['en' => 'Our Campus Tour', 'bn' => 'আমাদের ক্যাম্পাস ট্যুর', 'fr' => 'Visite de notre campus', 'es' => 'Recorrido por nuestro campus', 'ru' => 'Экскурсия по кампусу'],
    'tour_desc' => ['en' => 'Embark on a journey of knowledge, discovery, and growth at Nexora University. Our admissions process is designed to identify bright, motivated individuals who are eager to contribute to our dynamic academic community. Whether you\'re a recent high school graduate or a transfer student seeking a new academic home, we invite you to explore the possibilities that await you.', 'bn' => 'Nexora বিশ্ববিদ্যালয়ে জ্ঞান, আবিষ্কার ও বিকাশের এক যাত্রা শুরু করুন। আমাদের ভর্তি প্রক্রিয়া এমনভাবে সাজানো হয়েছে, যাতে মেধাবী ও উদ্যমী শিক্ষার্থীদের খুঁজে পাওয়া যায়, যারা আমাদের প্রাণবন্ত একাডেমিক পরিবেশে অবদান রাখতে আগ্রহী। আপনি সদ্য উচ্চ মাধ্যমিক পাস করা শিক্ষার্থী হোন বা নতুন একাডেমিক ঠিকানা খুঁজছেন এমন ট্রান্সফার শিক্ষার্থী, আপনার জন্য অপেক্ষমাণ সম্ভাবনাগুলো ঘুরে দেখার আমন্ত্রণ রইল।', 'fr' => 'Embarquez pour un voyage de connaissance, de découverte et d\'épanouissement à l\'Université Nexora. Notre processus d\'admission vise à repérer des personnes brillantes et motivées, désireuses de contribuer à notre communauté académique dynamique. Que vous veniez d\'obtenir votre diplôme de fin d\'études secondaires ou que vous soyez un étudiant en transfert à la recherche d\'un nouvel établissement, nous vous invitons à découvrir les possibilités qui vous attendent.', 'es' => 'Emprende un viaje de conocimiento, descubrimiento y crecimiento en la Universidad Nexora. Nuestro proceso de admisión está diseñado para identificar a personas brillantes y motivadas que deseen contribuir a nuestra dinámica comunidad académica. Tanto si acabas de terminar la secundaria como si eres un estudiante de traslado en busca de un nuevo hogar académico, te invitamos a descubrir las posibilidades que te esperan.', 'ru' => 'Отправьтесь в путешествие знаний, открытий и роста в Университете Nexora. Наш процесс поступления нацелен на поиск ярких и мотивированных людей, готовых внести вклад в наше динамичное академическое сообщество. Недавно окончили школу или ищете новое место учёбы для перевода — приглашаем вас открыть для себя ожидающие вас возможности.'],
    'tour_btn' => ['en' => 'Visit Campus', 'bn' => 'ক্যাম্পাস ঘুরে দেখুন', 'fr' => 'Visiter le campus', 'es' => 'Visitar el campus', 'ru' => 'Посетить кампус'],
];
$AO_DEFAULT_PLAIN = [
    'intro_image' => 'assets/images/feature/academic-1.jpg',
    'ug_image' => 'assets/images/feature/multi-1.jpg',
    'ug_btn_url' => 'undergraduate-programs.php',
    'gr_image' => 'assets/images/feature/multi-2.jpg',
    'gr_btn_url' => 'graduate-programs.php',
    'learn_image' => 'assets/images/feature/multi-3.jpg',
    'tour_image' => 'assets/images/about/video-thumb.jpg',
    'tour_video_url' => 'https://www.youtube.com/watch?v=Uwq1uiuM_9w',
    'tour_btn_url' => 'campus-life.php',
];
$AO_DEFAULT_STATS = [
    ['value' => ['en' => '90%', 'bn' => '৯০%', 'fr' => '90 %', 'es' => '90%', 'ru' => '90%'], 'text' => ['en' => 'Post-Graduation Success Rate', 'bn' => 'স্নাতক-পরবর্তী সাফল্যের হার', 'fr' => 'Taux de réussite après le diplôme', 'es' => 'Tasa de éxito tras la graduación', 'ru' => 'Успех выпускников после окончания']],
    ['value' => ['en' => 'Top 10', 'bn' => 'শীর্ষ ১০', 'fr' => 'Top 10', 'es' => 'Top 10', 'ru' => 'Топ-10'], 'text' => ['en' => 'Colleges That Create Futures', 'bn' => 'ভবিষ্যৎ গড়ার কলেজগুলোর মধ্যে', 'fr' => 'Des établissements qui façonnent l\'avenir', 'es' => 'Universidades que construyen futuros', 'ru' => 'Вузов, создающих будущее']],
    ['value' => ['en' => 'No. 1', 'bn' => '১ নম্বর', 'fr' => 'N° 1', 'es' => 'N.º 1', 'ru' => '№ 1'], 'text' => ['en' => 'In The Nation For Materials R&D', 'bn' => 'দেশে ম্যাটেরিয়ালস গবেষণা ও উন্নয়নে', 'fr' => 'Dans le pays en R&D sur les matériaux', 'es' => 'En el país en I+D de materiales', 'ru' => 'В стране по НИОКР в области материалов']],
];
$AO_DEFAULT_PROGRAMS = [
    ['level' => 'undergraduate', 'link_url' => 'department-cse.php', 'badge' => ['en' => 'B.Sc', 'bn' => 'বিএসসি', 'fr' => 'B.Sc', 'es' => 'B.Sc', 'ru' => 'B.Sc'], 'name' => ['en' => 'B.Sc. in Computer Science & Engineering', 'bn' => 'কম্পিউটার সায়েন্স অ্যান্ড ইঞ্জিনিয়ারিংয়ে বিএসসি', 'fr' => 'Licence (B.Sc.) en informatique et ingénierie', 'es' => 'Grado (B.Sc.) en Ciencias de la Computación e Ingeniería', 'ru' => 'Бакалавр (B.Sc.) компьютерных наук и инженерии']],
    ['level' => 'undergraduate', 'link_url' => 'department-bba.php', 'badge' => ['en' => 'BBA', 'bn' => 'বিবিএ', 'fr' => 'BBA', 'es' => 'BBA', 'ru' => 'BBA'], 'name' => ['en' => 'Business Administration', 'bn' => 'বিজনেস অ্যাডমিনিস্ট্রেশন', 'fr' => 'Administration des affaires', 'es' => 'Administración de Empresas', 'ru' => 'Деловое администрирование']],
    ['level' => 'undergraduate', 'link_url' => 'department-law.php', 'badge' => ['en' => 'LLB', 'bn' => 'এলএলবি', 'fr' => 'LLB', 'es' => 'LLB', 'ru' => 'LLB'], 'name' => ['en' => 'Bachelor of Laws in Law & Justice', 'bn' => 'আইন ও বিচারে ব্যাচেলর অব লজ', 'fr' => 'Licence en droit et justice', 'es' => 'Grado en Derecho y Justicia', 'ru' => 'Бакалавр права (право и правосудие)']],
    ['level' => 'undergraduate', 'link_url' => 'department-english.php', 'badge' => ['en' => 'BA', 'bn' => 'বিএ', 'fr' => 'BA', 'es' => 'BA', 'ru' => 'BA'], 'name' => ['en' => 'Bachelor of Arts in English', 'bn' => 'ইংরেজিতে ব্যাচেলর অব আর্টস', 'fr' => 'Licence ès lettres en anglais', 'es' => 'Grado en Artes en Inglés', 'ru' => 'Бакалавр гуманитарных наук (английский язык)']],
    ['level' => 'graduate', 'link_url' => 'department-law.php', 'badge' => ['en' => 'LLM', 'bn' => 'এলএলএম', 'fr' => 'LLM', 'es' => 'LLM', 'ru' => 'LLM'], 'name' => ['en' => 'Masters of Laws in Law & Justice', 'bn' => 'আইন ও বিচারে মাস্টার অব লজ', 'fr' => 'Master en droit et justice (LL.M.)', 'es' => 'Máster en Derecho y Justicia (LL.M.)', 'ru' => 'Магистр права (право и правосудие)']],
    ['level' => 'graduate', 'link_url' => 'department-bba.php', 'badge' => ['en' => 'MBA', 'bn' => 'এমবিএ', 'fr' => 'MBA', 'es' => 'MBA', 'ru' => 'MBA'], 'name' => ['en' => 'Masters of Business Administration', 'bn' => 'মাস্টার অব বিজনেস অ্যাডমিনিস্ট্রেশন', 'fr' => 'Master en administration des affaires (MBA)', 'es' => 'Máster en Administración de Empresas (MBA)', 'ru' => 'Магистр делового администрирования (MBA)']],
    ['level' => 'graduate', 'link_url' => 'department-cse.php', 'badge' => ['en' => 'M.Sc', 'bn' => 'এমএসসি', 'fr' => 'M.Sc', 'es' => 'M.Sc', 'ru' => 'M.Sc'], 'name' => ['en' => 'M.Sc. in Computer Science & Engineering', 'bn' => 'কম্পিউটার সায়েন্স অ্যান্ড ইঞ্জিনিয়ারিংয়ে এমএসসি', 'fr' => 'Master (M.Sc.) en informatique et ingénierie', 'es' => 'Máster (M.Sc.) en Ciencias de la Computación e Ingeniería', 'ru' => 'Магистр (M.Sc.) компьютерных наук и инженерии']],
];
$AO_DEFAULT_LEARNING = [
    ['btn_url' => '', 'title' => ['en' => 'Lifelong Learning', 'bn' => 'আজীবন শিক্ষা', 'fr' => 'Formation tout au long de la vie', 'es' => 'Aprendizaje permanente', 'ru' => 'Непрерывное образование'], 'desc' => ['en' => 'Nexora offers a wide range of programs, classes, internships, and an entire online high school.', 'bn' => 'Nexora বিভিন্ন ধরনের প্রোগ্রাম, ক্লাস, ইন্টার্নশিপ এবং একটি পূর্ণাঙ্গ অনলাইন হাই স্কুলের সুযোগ দেয়।', 'fr' => 'Nexora propose un large éventail de programmes, de cours, de stages et même un lycée entièrement en ligne.', 'es' => 'Nexora ofrece una amplia variedad de programas, clases, prácticas y toda una escuela secundaria en línea.', 'ru' => 'Nexora предлагает широкий выбор программ, занятий, стажировок и даже полноценную онлайн-школу.'], 'btn_text' => ['en' => 'Nexora Undergraduate', 'bn' => 'Nexora স্নাতক', 'fr' => 'Nexora premier cycle', 'es' => 'Nexora Pregrado', 'ru' => 'Nexora Бакалавриат']],
    ['btn_url' => '', 'title' => ['en' => 'Professional Development', 'bn' => 'পেশাগত উন্নয়ন', 'fr' => 'Développement professionnel', 'es' => 'Desarrollo profesional', 'ru' => 'Профессиональное развитие'], 'desc' => ['en' => 'Explore the major fields of undergraduate study and professional opportunities.', 'bn' => 'স্নাতক পর্যায়ের প্রধান অধ্যয়ন ক্ষেত্র এবং পেশাগত সুযোগগুলো ঘুরে দেখুন।', 'fr' => 'Découvrez les principaux domaines d\'études de premier cycle et les perspectives professionnelles.', 'es' => 'Explora las principales áreas de estudio de pregrado y las oportunidades profesionales.', 'ru' => 'Изучите основные направления бакалавриата и профессиональные возможности.'], 'btn_text' => ['en' => 'Professional Development', 'bn' => 'পেশাগত উন্নয়ন', 'fr' => 'Développement professionnel', 'es' => 'Desarrollo profesional', 'ru' => 'Профессиональное развитие']],
];

/* Sections of the page (website order). texts: field => English required? urls: field => page | video */
$AO_SECTIONS = [
    'intro' => ['name' => 'Intro', 'texts' => ['intro_title' => true, 'intro_desc' => false], 'image' => 'intro_image', 'urls' => []],
    'stats' => ['name' => 'Fun Facts', 'texts' => [], 'image' => '', 'urls' => []],
    'ug'    => ['name' => 'Undergraduate Education', 'texts' => ['ug_title' => true, 'ug_desc' => false, 'ug_btn' => false],
                'image' => 'ug_image', 'urls' => ['ug_btn_url' => 'page']],
    'gr'    => ['name' => 'Graduate Education', 'texts' => ['gr_title' => true, 'gr_desc' => false, 'gr_btn' => false],
                'image' => 'gr_image', 'urls' => ['gr_btn_url' => 'page']],
    'learn' => ['name' => 'Lifelong Learning', 'texts' => [], 'image' => 'learn_image', 'urls' => []],
    'tour'  => ['name' => 'Campus Tour', 'texts' => ['tour_title' => true, 'tour_desc' => false, 'tour_btn' => false],
                'image' => 'tour_image', 'urls' => ['tour_video_url' => 'video', 'tour_btn_url' => 'page']],
];

/* Repeating items. texts: field => [max length, English required?] */
$AO_ITEMS = [
    'stat'    => ['table' => 'academic_overview_stats', 'name' => 'Fun fact', 'anchor' => 'sec-stats',
                  'required' => 'English number and text are required.',
                  'texts' => ['value' => [100, true], 'text' => [255, true]]],
    'program' => ['table' => 'academic_overview_programs', 'name' => 'Program', 'anchor' => 'sec-ug',
                  'required' => 'English program name is required.',
                  'texts' => ['name' => [255, true], 'badge' => [50, false]]],
    'learn'   => ['table' => 'academic_overview_learning', 'name' => 'Item', 'anchor' => 'sec-learn',
                  'required' => 'English title is required.',
                  'texts' => ['title' => [255, true], 'desc' => [2000, false], 'btn_text' => [100, false]]],
];

/* ---------- Helpers ---------- */
function ao_langs()
{
    return ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
}

function ao_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function ao_attr_json($data)
{
    return ao_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function ao_flash($type, $text)
{
    $_SESSION['ao_flash'] = ['type' => $type, 'text' => $text];
}

function ao_back($anchor = '')
{
    global $AO_PAGE;
    header('Location: ' . $AO_PAGE . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function ao_fail($text, $anchor = '')
{
    ao_flash('danger', $text);
    ao_back($anchor);
}

function ao_csrf()
{
    if (empty($_SESSION['ao_csrf'])) $_SESSION['ao_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['ao_csrf'];
}

function ao_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . ao_e(ao_csrf()) . '">';
}

function ao_post_langs($prefix, $max = 255)
{
    $out = [];
    foreach (array_keys(ao_langs()) as $l) {
        $v = str_replace("\r\n", "\n", trim((string)($_POST[$prefix . '_' . $l] ?? '')));
        $out[$l] = mb_substr($v, 0, $max);
    }
    return $out;
}

function ao_row_langs(array $row, $base)
{
    $out = [];
    foreach (array_keys(ao_langs()) as $l) $out[$l] = (string)($row[$base . '_' . $l] ?? '');
    return $out;
}

function ao_lang_cols($base, array $values)
{
    $out = [];
    foreach (array_keys(ao_langs()) as $l) $out[$base . '_' . $l] = (string)($values[$l] ?? '');
    return $out;
}

function ao_t(array $row, $base, $lang)
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
}

function ao_on(array $set, $key)
{
    return ($set[$key . '_status'] ?? 'Active') === 'Active';
}

function ao_chips(array $row, array $bases)
{
    $html = '<div class="ao-chips">';
    foreach (ao_langs() as $l => $name) {
        if ($l === 'en') continue;
        $done = true;
        foreach ($bases as $b) {
            if (trim((string)($row[$b . '_en'] ?? '')) === '') continue;
            if (trim((string)($row[$b . '_' . $l] ?? '')) === '') $done = false;
        }
        $html .= '<span class="ao-chip ' . ($done ? 'ok' : 'miss') . '" title="' . ao_e($name) . ': '
            . ($done ? 'translated' : 'missing, English is shown') . '">' . strtoupper($l) . '</span>';
    }
    return $html . '</div>';
}

function ao_lang_tabs()
{
    $html = '<div class="ao-lang-tabs" role="tablist">';
    foreach (ao_langs() as $code => $name) {
        $html .= '<button type="button" class="ao-lang-tab' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '">'
            . ao_e($name) . ($code === 'en' ? ' <span class="ao-req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

/* One input per language; only the active language is visible. */
function ao_lang_input($name, array $values, $maxlength = 255, $placeholder = '', $required = true)
{
    $html = '';
    foreach (ao_langs() as $code => $label) {
        $ph = $code === 'en' ? $placeholder : $label . ' (empty = English)';
        $html .= '<input type="text" class="ao-input" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . ao_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '" value="' . ao_e($values[$code] ?? '') . '"'
            . ' placeholder="' . ao_e($ph) . '"' . ($code === 'en' && $required ? ' required' : '') . '>';
    }
    return $html;
}

function ao_lang_textarea($name, array $values, $maxlength = 5000, $placeholder = '', $rows = 4, $required = false)
{
    $html = '';
    foreach (ao_langs() as $code => $label) {
        $ph = $code === 'en' ? $placeholder : $label . ' (empty = English)';
        $html .= '<textarea class="ao-input ao-textarea" rows="' . (int)$rows . '" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . ao_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '" placeholder="' . ao_e($ph) . '"'
            . ($code === 'en' && $required ? ' required' : '') . '>' . ao_e($values[$code] ?? '') . '</textarea>';
    }
    return $html;
}

function ao_section_head($num, $key, $icon, $sub, array $set, array $chipBases = [], $right = '')
{
    global $AO_SECTIONS;
    $on = ao_on($set, $key);
    return '<div class="ao-head"><div>'
        . '<h3><span class="ao-num">' . (int)$num . '</span> <i class="fa-solid ' . ao_e($icon) . '"></i> ' . ao_e($AO_SECTIONS[$key]['name'])
        . ' <span class="ao-state ' . ($on ? 'on' : 'off') . '">' . ($on ? 'Shown' : 'Hidden') . '</span></h3>'
        . '<div class="ao-muted">' . $sub . '</div></div>'
        . '<div class="ao-head-right">' . ($chipBases ? ao_chips($set, $chipBases) : '') . $right . '</div></div>';
}


function ao_section_foot($key, array $set, $saveLabel)
{
    $on = ao_on($set, $key);
    return '<div class="ao-form-foot">'
        . '<div class="ao-foot-status"><label>Show this section on the website</label>'
        . '<select class="ao-select" name="status">'
        . '<option value="Active"' . ($on ? ' selected' : '') . '>Show (Active)</option>'
        . '<option value="Inactive"' . ($on ? '' : ' selected') . '>Hide (Inactive)</option>'
        . '</select></div>'
        . '<button type="submit" class="ao-btn ao-btn-primary ao-btn-sq"><i class="fa-solid fa-floppy-disk"></i> ' . ao_e($saveLabel) . '</button>'
        . '</div>';
}


function ao_image_field($col, array $set, $label, $hint)
{
    global $AO_DEFAULT_PLAIN;
    $cur = (string)($set[$col] ?? '');
    $def = (string)($AO_DEFAULT_PLAIN[$col] ?? '');
    $html = '<div class="ao-imgbox"><label>' . ao_e($label) . '</label>'
        . '<img class="ao-img-prev" src="' . ao_e(ao_img_src($cur !== '' ? $cur : $def)) . '" data-current="' . ao_e(ao_img_src($cur !== '' ? $cur : $def)) . '"'
        . ' data-default="' . ao_e(ao_img_src($def)) . '" alt="">'
        . '<label class="ao-file"><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp" data-ao-img hidden>'
        . ' <i class="fa-regular fa-image"></i> Choose a new image
            <small>' . ao_e($hint) . '<br>JPG, PNG, WEBP · Max 5 MB · Leave empty to keep the existing image</small></label>';
    if ($cur !== '' && $cur !== $def) {
        $html .= '<label class="ao-check"><input type="checkbox" name="image_default" value="1" data-ao-img-default> Use the default theme image again</label>';
    }
    return $html . '</div>';
}

function ao_exec($conn, $sql, $types = '', array $params = [])
{
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return false;
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

function ao_rows($conn, $sql, $types = '', array $params = [])
{
    $rows = [];
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
        mysqli_stmt_close($stmt);
    } catch (Throwable $e) {
        return [];
    }
    return $rows;
}

function ao_types(array $data, array $intCols)
{
    $types = '';
    foreach (array_keys($data) as $c) $types .= in_array($c, $intCols, true) ? 'i' : 's';
    return $types;
}

function ao_insert($conn, $table, array $data, array $intCols = [])
{
    $cols = array_keys($data);
    return ao_exec($conn, "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES ("
        . implode(', ', array_fill(0, count($cols), '?')) . ")", ao_types($data, $intCols), array_values($data));
}

function ao_update($conn, $table, array $data, $id, array $intCols = [])
{
    $sets = [];
    foreach (array_keys($data) as $c) $sets[] = "`$c` = ?";
    return ao_exec($conn, "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE id = ?",
        ao_types($data, $intCols) . 'i', array_merge(array_values($data), [(int)$id]));
}


function ao_url_ok($url)
{
    if ($url === '#' || preg_match('~^https?://[^\s<>"\']+$~i', $url)) return true;
    return (bool)preg_match('~^[a-z0-9_\-./?=&%#]+$~i', $url) && !preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url);
}

function ao_video_ok($url)
{
    return (bool)preg_match('~^https?://[^\s<>"\']+$~i', $url);
}


function ao_img_src($path)
{
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^(https?:)?//~i', $path)) return $path;
    return '../' . ltrim($path, '/');
}

function ao_image_cols()
{
    global $AO_SECTIONS;
    $cols = [];
    foreach ($AO_SECTIONS as $s) if ($s['image'] !== '') $cols[] = $s['image'];
    return $cols;
}


function ao_delete_upload($conn, $path)
{
    global $AO_UPLOAD_WEB;
    $path = (string)$path;
    if ($path === '' || strpos($path, $AO_UPLOAD_WEB) !== 0 || strpos($path, '..') !== false) return;
    $cols = ao_image_cols();
    $where = implode(' OR ', array_map(function ($c) { return "`$c` = ?"; }, $cols));
    if (ao_rows($conn, "SELECT id FROM academic_overview_settings WHERE $where LIMIT 1", str_repeat('s', count($cols)), array_fill(0, count($cols), $path))) return;
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) @unlink($disk);
}

function ao_upload_image($field, $prefix, &$error)
{
    global $AO_UPLOAD_DIR, $AO_UPLOAD_WEB;
    $error = '';
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return '';
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) { $error = 'Image upload failed. Please choose the image again.'; return ''; }
    if ($f['size'] > 5 * 1024 * 1024) { $error = 'Image must be 5 MB or smaller.'; return ''; }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) { $error = 'Only JPG, PNG and WEBP images are allowed.'; return ''; }
    if (!is_dir($AO_UPLOAD_DIR)) @mkdir($AO_UPLOAD_DIR, 0775, true);
    if (!is_dir($AO_UPLOAD_DIR) || !is_writable($AO_UPLOAD_DIR)) { $error = 'Upload folder is not writable: ' . $AO_UPLOAD_WEB; return ''; }
    $name = $prefix . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $AO_UPLOAD_DIR . $name)) { $error = 'Could not save the uploaded image.'; return ''; }
    return $AO_UPLOAD_WEB . $name;
}

function ao_default_settings()
{
    global $AO_SECTIONS, $AO_DEFAULT_TEXT, $AO_DEFAULT_PLAIN;
    $data = [];
    foreach (array_keys($AO_SECTIONS) as $k) $data[$k . '_status'] = 'Active';
    foreach ($AO_DEFAULT_TEXT as $base => $values) $data += ao_lang_cols($base, $values);
    return $data + $AO_DEFAULT_PLAIN;
}

function ao_insert_default_items($conn)
{
    global $AO_DEFAULT_STATS, $AO_DEFAULT_PROGRAMS, $AO_DEFAULT_LEARNING;
    $ok = true;
    foreach ($AO_DEFAULT_STATS as $i => $it) {
        $ok = $ok && ao_insert($conn, 'academic_overview_stats', ao_lang_cols('value', $it['value']) + ao_lang_cols('text', $it['text'])
            + ['sort_order' => $i + 1, 'status' => 'Active'], ['sort_order']);
    }
    $order = ['undergraduate' => 0, 'graduate' => 0];
    foreach ($AO_DEFAULT_PROGRAMS as $it) {
        $ok = $ok && ao_insert($conn, 'academic_overview_programs', ['level' => $it['level']] + ao_lang_cols('name', $it['name'])
            + ao_lang_cols('badge', $it['badge']) + ['link_url' => $it['link_url'], 'sort_order' => ++$order[$it['level']], 'status' => 'Active'], ['sort_order']);
    }
    foreach ($AO_DEFAULT_LEARNING as $i => $it) {
        $ok = $ok && ao_insert($conn, 'academic_overview_learning', ao_lang_cols('title', $it['title']) + ao_lang_cols('desc', $it['desc'])
            + ao_lang_cols('btn_text', $it['btn_text']) + ['btn_url' => $it['btn_url'], 'sort_order' => $i + 1, 'status' => 'Active'], ['sort_order']);
    }
    return $ok;
}

function ao_toggle_form($type, $id, $status)
{
    $on = $status === 'Active';
    return '<form method="post" class="ao-inline">' . ao_csrf_field()
        . '<input type="hidden" name="action" value="item_toggle"><input type="hidden" name="type" value="' . ao_e($type) . '">'
        . '<input type="hidden" name="id" value="' . (int)$id . '">'
        . '<button type="submit" class="ao-badge ' . ($on ? 'active' : 'inactive') . '" title="Click to ' . ($on ? 'hide' : 'show') . '">● '
        . ($on ? 'Active' : 'Inactive') . '</button></form>';
}


function ao_item_actions($modal, $editTitle, array $fill, $type, $id, $text)
{
    return '<div class="ao-iconbtns">'
        . '<button type="button" class="ao-icon edit" title="Edit" data-ao-open="' . ao_e($modal) . '" data-ao-title="' . ao_e($editTitle) . '"'
        . ' data-ao-fill="' . ao_attr_json($fill) . '"><i class="fa-solid fa-pen"></i></button>'
        . '<button type="button" class="ao-icon del" title="Delete" data-ao-open="aoDelModal"'
        . ' data-ao-fill="' . ao_attr_json(['type' => $type, 'id' => (int)$id, '__text' => $text]) . '"><i class="fa-solid fa-trash"></i></button>'
        . '</div>';
}


function ao_item_fill(array $row, array $bases, array $extra = [])
{
    $fill = ['id' => (int)$row['id'], 'sort_order' => (int)$row['sort_order'], 'status' => $row['status']];
    foreach ($extra as $c) $fill[$c] = (string)($row[$c] ?? '');
    foreach ($bases as $b) $fill += ao_lang_cols($b, ao_row_langs($row, $b));
    return $fill;
}

/* ---------- Tables present? ---------- */
$aoDbError = '';
foreach (['academic_overview_settings', 'academic_overview_stats', 'academic_overview_programs', 'academic_overview_learning'] as $aoTable) {
    try {
        if (!mysqli_query($conn, "SELECT 1 FROM `$aoTable` LIMIT 1")) throw new Exception('missing');
    } catch (Throwable $e) {
        $aoDbError = "Table `$aoTable` was not found. Import academic_overview.sql in phpMyAdmin.";
        break;
    }
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($aoDbError !== '') ao_fail($aoDbError);
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(ao_csrf(), $_POST['csrf'])) ao_fail('Your session expired. Please try again.');
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $status = (($_POST['status'] ?? 'Active') === 'Inactive') ? 'Inactive' : 'Active';

    switch ($action) {
        /* ----- one section of the page: texts, links, image, show / hide ----- */
        case 'section_save':
            $key = (string)($_POST['section'] ?? '');
            if (!isset($AO_SECTIONS[$key])) ao_fail('Unknown section.');
            $sec = $AO_SECTIONS[$key];
            $anchor = 'sec-' . $key;

            $fields = [];
            foreach ($sec['texts'] as $base => $required) {
                $v = ao_post_langs($base, $AO_TEXT_TYPE[$base] === 'text' ? 5000 : 255);
                if ($required && $v['en'] === '') ao_fail('English title is required.', $anchor);
                $fields += ao_lang_cols($base, $v);
            }
            foreach ($sec['urls'] as $col => $kind) {
                $u = mb_substr(trim((string)($_POST[$col] ?? '')), 0, 255);
                if ($u !== '' && $kind === 'video' && !ao_video_ok($u)) ao_fail('Video link must be a full link, e.g. https://www.youtube.com/watch?v=...', $anchor);
                if ($u !== '' && $kind === 'page' && !ao_url_ok($u)) ao_fail('Button link must be a page like campus-life.php, # or a full https:// link.', $anchor);
                $fields[$col] = $u;
            }

            $imgCol = $sec['image'];
            $oldImage = '';
            $newImage = '';
            if ($imgCol !== '') {
                $cur = ao_rows($conn, "SELECT `$imgCol` AS img FROM academic_overview_settings WHERE id = 1");
                $oldImage = $cur ? (string)$cur[0]['img'] : '';
                $newImage = ao_upload_image('image_file', $key, $upErr);
                if ($upErr !== '') ao_fail($upErr, $anchor);
                if ($newImage !== '') $fields[$imgCol] = $newImage;
                elseif (!empty($_POST['image_default'])) $fields[$imgCol] = $AO_DEFAULT_PLAIN[$imgCol];
            }
            $fields[$key . '_status'] = $status;

            $ok = ao_update($conn, 'academic_overview_settings', $fields, 1);
            if ($ok && $imgCol !== '' && isset($fields[$imgCol]) && $fields[$imgCol] !== $oldImage) ao_delete_upload($conn, $oldImage);
            if (!$ok && $newImage !== '') ao_delete_upload($conn, $newImage);
            ao_flash($ok ? 'success' : 'danger', $ok ? $sec['name'] . ' saved.' : 'Could not save ' . $sec['name'] . '.');
            ao_back($anchor);

        /* ----- fun fact / program / lifelong learning item ----- */
        case 'item_save':
            $type = (string)($_POST['type'] ?? '');
            if (!isset($AO_ITEMS[$type])) ao_fail('Unknown item type.');
            $cfg = $AO_ITEMS[$type];
            $anchor = $cfg['anchor'];
            $data = [];
            if ($type === 'program') {
                $level = (string)($_POST['level'] ?? '');
                if (!isset($AO_LEVELS[$level])) ao_fail('Please choose Undergraduate or Graduate.', $anchor);
                $anchor = $level === 'graduate' ? 'sec-gr' : 'sec-ug';
                $data['level'] = $level;
            }
            foreach ($cfg['texts'] as $base => $rule) {
                $v = ao_post_langs($base, $rule[0]);
                if ($rule[1] && $v['en'] === '') ao_fail($cfg['required'], $anchor);
                $data += ao_lang_cols($base, $v);
            }
            $urlCol = $type === 'program' ? 'link_url' : ($type === 'learn' ? 'btn_url' : '');
            if ($urlCol !== '') {
                $u = mb_substr(trim((string)($_POST[$urlCol] ?? '')), 0, 255);
                if ($u !== '' && !ao_url_ok($u)) ao_fail('Link must be a page like department-cse.php, # or a full https:// link.', $anchor);
                $data[$urlCol] = $u;
            }
            $data['sort_order'] = max(1, (int)($_POST['sort_order'] ?? 1));
            $data['status'] = $status;

            if ($id > 0) {
                if (!ao_rows($conn, "SELECT id FROM `{$cfg['table']}` WHERE id = ?", 'i', [$id])) ao_fail('This ' . strtolower($cfg['name']) . ' no longer exists.', $anchor);
                $ok = ao_update($conn, $cfg['table'], $data, $id, ['sort_order']);
            } else {
                $ok = ao_insert($conn, $cfg['table'], $data, ['sort_order']);
            }
            ao_flash($ok ? 'success' : 'danger', $ok ? $cfg['name'] . ' saved.' : 'Could not save the ' . strtolower($cfg['name']) . '.');
            ao_back($anchor);

        case 'item_toggle':
        case 'item_delete':
            $type = (string)($_POST['type'] ?? '');
            if (!isset($AO_ITEMS[$type])) ao_fail('Unknown item type.');
            $cfg = $AO_ITEMS[$type];
            $anchor = $cfg['anchor'];
            if ($type === 'program') {
                $lv = ao_rows($conn, "SELECT level FROM academic_overview_programs WHERE id = ?", 'i', [$id]);
                if ($lv && $lv[0]['level'] === 'graduate') $anchor = 'sec-gr';
            }
            if ($action === 'item_toggle') {
                $ok = ao_exec($conn, "UPDATE `{$cfg['table']}` SET status = IF(status = 'Active', 'Inactive', 'Active'), updated_at = NOW() WHERE id = ?", 'i', [$id]);
                ao_flash($ok ? 'success' : 'danger', $ok ? 'Status updated.' : 'Could not update the status.');
            } else {
                $ok = ao_exec($conn, "DELETE FROM `{$cfg['table']}` WHERE id = ?", 'i', [$id]);
                ao_flash($ok ? 'success' : 'danger', $ok ? $cfg['name'] . ' deleted.' : 'Could not delete the ' . strtolower($cfg['name']) . '.');
            }
            ao_back($anchor);

        /* ----- everything back to the original page (5 languages) ----- */
        case 'reset_all':
            $cols = ao_image_cols();
            $cur = ao_rows($conn, "SELECT `" . implode('`, `', $cols) . "` FROM academic_overview_settings WHERE id = 1");
            try { mysqli_begin_transaction($conn); } catch (Throwable $e) { }
            $ok = ao_update($conn, 'academic_overview_settings', ao_default_settings(), 1)
                && ao_exec($conn, "DELETE FROM academic_overview_stats")
                && ao_exec($conn, "DELETE FROM academic_overview_programs")
                && ao_exec($conn, "DELETE FROM academic_overview_learning")
                && ao_insert_default_items($conn);
            try { $ok ? mysqli_commit($conn) : mysqli_rollback($conn); } catch (Throwable $e) { }
            if ($ok && $cur) foreach ($cur[0] as $img) ao_delete_upload($conn, $img);
            ao_flash($ok ? 'success' : 'danger', $ok ? 'Default Academic Overview content restored (5 languages).' : 'Could not restore the defaults.');
            ao_back();

        default:
            ao_fail('Unknown action.');
    }
}

/* ---------- Load ---------- */
$aoFlash = $_SESSION['ao_flash'] ?? null;
unset($_SESSION['ao_flash']);
$AO_LANG_LIST = ao_langs();

$aoSet = [];
$aoStats = [];
$aoPrograms = ['undergraduate' => [], 'graduate' => []];
$aoLearning = [];
if ($aoDbError === '') {
    $rows = ao_rows($conn, "SELECT * FROM academic_overview_settings WHERE id = 1 LIMIT 1");
    if (!$rows) {
        ao_insert($conn, 'academic_overview_settings', ['id' => 1] + ao_default_settings(), ['id']);
        $rows = ao_rows($conn, "SELECT * FROM academic_overview_settings WHERE id = 1 LIMIT 1");
    }
    $aoSet = $rows ? $rows[0] : [];
    $aoStats = ao_rows($conn, "SELECT * FROM academic_overview_stats ORDER BY sort_order ASC, id ASC");
    foreach (ao_rows($conn, "SELECT * FROM academic_overview_programs ORDER BY sort_order ASC, id ASC") as $r) {
        $aoPrograms[isset($aoPrograms[$r['level']]) ? $r['level'] : 'undergraduate'][] = $r;
    }
    $aoLearning = ao_rows($conn, "SELECT * FROM academic_overview_learning ORDER BY sort_order ASC, id ASC");
}

function ao_next_order(array $rows)
{
    $n = 1;
    foreach ($rows as $r) $n = max($n, (int)$r['sort_order'] + 1);
    return $n;
}

function ao_active(array $rows)
{
    return array_values(array_filter($rows, function ($r) { return ($r['status'] ?? '') === 'Active'; }));
}

$aoShownCount = 0;
foreach (array_keys($AO_SECTIONS) as $k) if ($aoSet && ao_on($aoSet, $k)) $aoShownCount++;
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Academic Overview</title>
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <link rel="shortcut icon" href="images/fav.png" />
  <link rel="stylesheet" href="assets/css/all.min.css">

  <style>
    .ao {
        --text: #0f172a;
        --muted: #64748b;
        --line: #e7edf5;
        --primary: #1d4ed8;
        --danger: #dc2626;
        --maroon: #8b0c23;
        --shadow: 0 14px 40px rgba(16, 24, 40, .08);
        max-width: 1280px;
        margin: 0 auto;
        color: var(--text);
    }

    .ao-card {
        background: #fff;
        border: 1px solid rgba(231, 237, 245, .9);
        border-radius: 18px;
        box-shadow: var(--shadow);
        padding: 24px;
        margin: 0 0 22px;
    }

    @media (min-width: 992px) {
        .ao-card {
            padding: 28px 32px;
        }
    }

    .ao-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        flex-wrap: wrap;
    }

    .ao h1 {
        margin: 0;
        font-size: 38px;
        line-height: 1.1;
        font-weight: 900;
        letter-spacing: -.03em;
    }

    .ao h3 {
        margin: 0;
        font-size: 20px;
        font-weight: 900;
    }

    .ao-sub {
        margin-top: 8px;
        color: var(--muted);
        font-size: 13px;
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .ao-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 999px;
        border: 1px solid var(--line);
        background: #fff;
    }

    .ao-pill code {
        font-size: 12px;
        color: #b91c1c;
        font-weight: 700;
    }

    .ao-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        align-items: center;
    }

    .ao-actions form,
    .ao-inline {
        display: inline;
        margin: 0;
    }

    .ao-btn {
        border: 0;
        cursor: pointer;
        border-radius: 999px;
        padding: 12px 18px;
        font-weight: 800;
        font-size: 14px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        box-shadow: 0 10px 20px rgba(0, 0, 0, .08);
        text-decoration: none;
        transition: transform .15s ease, filter .15s ease;
    }

    .ao-btn:hover {
        transform: translateY(-1px);
        filter: brightness(.96);
    }

    .ao-btn-primary {
        background: var(--primary);
        color: #fff;
    }

    .ao-btn-danger {
        background: var(--danger);
        color: #fff;
    }

    .ao-btn-light {
        background: #fff;
        color: #0f172a;
        border: 1px solid var(--line);
        box-shadow: none;
    }

    .ao-btn-sq {
        border-radius: 12px;
        height: 46px;
    }

    .ao-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 14px;
    }

    .ao-muted {
        color: var(--muted);
        font-size: 13px;
    }

    .ao-req {
        color: #dc2626;
    }

    .ao-alert {
        position: relative;
        border-radius: 12px;
        padding: 12px 44px 12px 14px;
        margin: 14px 0 0;
        font-weight: 600;
    }

    .ao-alert.ok {
        background: #ecfdf5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    .ao-alert.err {
        background: #fef2f2;
        color: #991b1b;
        border: 1px solid #fecaca;
    }

    .ao-alert-x {
        position: absolute;
        right: 10px;
        top: 8px;
        border: 0;
        background: transparent;
        font-size: 20px;
        line-height: 1;
        cursor: pointer;
        color: inherit;
    }

    .ao-lang-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin: 0 0 14px;
        padding: 4px;
        background: #f3f4f6;
        border-radius: 12px;
    }

    .ao-lang-tab {
        border: 0;
        background: transparent;
        border-radius: 9px;
        padding: 8px 14px;
        font-weight: 700;
        color: #374151;
        cursor: pointer;
    }

    .ao-lang-tab:hover {
        background: #e5e7eb;
    }

    .ao-lang-tab.active {
        background: #fff;
        color: #111827;
        box-shadow: 0 2px 8px rgba(16, 24, 40, .10);
    }

    .ao-lang-scope [data-lang-pane][hidden] {
        display: none !important;
    }

    .ao-lang-name {
        font-weight: 600;
        color: #6b7280;
        font-size: 12px;
    }

    .ao-chips {
        display: block;
        margin-top: 4px;
    }

    .ao-chip {
        display: inline-block;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: .3px;
        border-radius: 6px;
        padding: 2px 6px;
        margin: 2px 4px 0 0;
    }

    .ao-chip.ok {
        background: #dcfce7;
        color: #166534;
    }

    .ao-chip.miss {
        background: #f3f4f6;
        color: #9ca3af;
        text-decoration: line-through;
    }

    .ao label {
        font-weight: 800;
        font-size: 13px;
        display: block;
        margin: 0 0 6px;
    }

    .ao-input,
    .ao-select {
        width: 100%;
        height: 46px;
        border-radius: 12px;
        border: 1px solid #cfd8e3;
        padding: 0 14px;
        font-size: 15px;
        outline: none;
        background: #fff;
        color: #0f172a;
    }

    .ao-input:focus,
    .ao-select:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(29, 78, 216, .12);
    }

    .ao-grid-4 {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }

    .ao-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    @media (max-width: 1100px) {
        .ao-grid-4 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 700px) {
        .ao-grid-4,
        .ao-grid-2 {
            grid-template-columns: 1fr;
        }
    }

    .ao-form-foot {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 16px;
    }

    .ao-tablewrap {
        border: 1px solid var(--line);
        border-radius: 14px;
        overflow: auto;
    }

    .ao-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 900px;
    }

    .ao-table thead th {
        background: #f8fafc;
        padding: 13px 12px;
        text-align: left;
        font-weight: 900;
        font-size: 13px;
        border-bottom: 1px solid var(--line);
        white-space: nowrap;
    }

    .ao-table td {
        padding: 12px;
        border-top: 1px solid var(--line);
        vertical-align: middle;
        font-size: 14px;
    }

    .ao-table tbody tr:hover {
        background: #fafbfd;
    }

    .ao-badge {
        border: 0;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border-radius: 999px;
        font-weight: 900;
        font-size: 12px;
    }

    .ao-badge.active {
        background: #dcfce7;
        color: #065f46;
    }

    .ao-badge.inactive {
        background: #fee2e2;
        color: #991b1b;
    }

    .ao-iconbtns {
        display: flex;
        gap: 6px;
    }

    .ao-icon {
        border: 0;
        width: 40px;
        height: 36px;
        border-radius: 10px;
        cursor: pointer;
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .ao-icon.edit {
        background: #1d4ed8;
    }

    .ao-icon.del {
        background: #ef4444;
    }

    .ao-empty td {
        text-align: center;
        color: var(--muted);
        padding: 26px !important;
    }

    /* Modal (own class names, no Bootstrap JS needed) */
    body.ao-modal-open {
        overflow: hidden !important;
    }

    .ao-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(2, 6, 23, .55);
        display: none;
        align-items: flex-start;
        justify-content: center;
        padding: 20px;
        z-index: 9999;
        overflow-y: auto;
    }

    .ao-backdrop.show {
        display: flex;
    }

    .ao-modal {
        width: min(900px, 100%);
        background: #fff;
        border-radius: 18px;
        box-shadow: 0 28px 80px rgba(0, 0, 0, .35);
        overflow: hidden;
        max-height: calc(100vh - 40px);
        display: flex;
        flex-direction: column;
    }

    .ao-modal > form {
        display: flex;
        flex-direction: column;
        min-height: 0;
        max-height: calc(100vh - 40px);
        margin: 0;
    }

    .ao-modal-md {
        width: min(720px, 100%);
    }

    .ao-modal-sm {
        width: min(520px, 100%);
    }

    .ao-modal-h {
        padding: 16px 20px;
        border-bottom: 1px solid var(--line);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex: 0 0 auto;
    }

    .ao-modal-h h3 {
        font-size: 19px;
    }

    .ao-x {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        border: 1px solid var(--line);
        background: #fff;
        cursor: pointer;
        font-size: 22px;
        line-height: 1;
    }

    .ao-modal-b {
        padding: 18px 20px;
        overflow-y: auto;
        flex: 1 1 auto;
        min-height: 0;
    }

    .ao-modal-f {
        padding: 14px 20px;
        border-top: 1px solid var(--line);
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        flex: 0 0 auto;
    }

    .ao-file {
        display: block;
        width: 100%;
        border: 2px dashed #cfd5e4;
        border-radius: 14px;
        background: #f8faff;
        padding: 22px 14px;
        text-align: center;
        cursor: pointer;
        font-weight: 700;
        color: #2d3142;
    }

    .ao-file:hover {
        border-color: #4b49ac;
        background: #f3f4ff;
    }

    .ao-file i {
        font-size: 28px;
        color: #4b49ac;
        display: block;
        margin-bottom: 6px;
    }

    .ao-file small {
        display: block;
        color: #8a90a2;
        font-weight: 500;
        margin-top: 4px;
    }

    /* ===== Academic Overview extras ===== */
    .ao-head-right {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }

    .ao-num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 9px;
        background: #eef2ff;
        color: #3730a3;
        font-size: 14px;
        font-weight: 900;
        vertical-align: 2px;
    }

    .ao-state {
        display: inline-block;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: .3px;
        border-radius: 999px;
        padding: 4px 9px;
        vertical-align: 4px;
        margin-left: 4px;
    }

    .ao-state.on {
        background: #dcfce7;
        color: #166534;
    }

    .ao-state.off {
        background: #fee2e2;
        color: #991b1b;
    }

    .ao-jump {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid var(--line);
    }

    .ao-jump-link {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 13px;
        border-radius: 999px;
        border: 1px solid var(--line);
        background: #f8fafc;
        color: #0f172a;
        font-weight: 700;
        font-size: 13px;
        text-decoration: none;
    }

    .ao-jump-link:hover {
        background: #eef2ff;
        color: #1d4ed8;
        text-decoration: none;
    }

    .ao-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        display: inline-block;
    }

    .ao-dot.on {
        background: #16a34a;
    }

    .ao-dot.off {
        background: #dc2626;
    }

    .ao-card[id] {
        scroll-margin-top: 84px;
    }

    .ao-textarea {
        height: auto;
        min-height: 110px;
        padding: 12px 14px;
        line-height: 1.55;
        resize: vertical;
    }

    .ao-mt {
        margin-top: 14px !important;
    }

    .ao-split {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 320px;
        gap: 24px;
        align-items: start;
    }

    @media (max-width: 1100px) {
        .ao-split {
            grid-template-columns: 1fr;
        }
    }

    .ao-imgbox {
        border: 1px solid var(--line);
        border-radius: 14px;
        padding: 14px;
        background: #fbfcfe;
    }

    .ao-img-prev {
        width: 100%;
        aspect-ratio: 16 / 10;
        object-fit: cover;
        border-radius: 10px;
        border: 1px solid var(--line);
        background: #f1f5f9;
        display: block;
        margin-bottom: 12px;
    }

    .ao-imgbox .ao-file {
        padding: 14px 12px;
    }

    .ao-imgbox .ao-file i {
        font-size: 22px;
    }

    .ao-check {
        display: flex !important;
        align-items: center;
        gap: 8px;
        margin: 12px 0 0 !important;
        font-weight: 700 !important;
        font-size: 13px;
        color: #334155;
        cursor: pointer;
    }

    .ao-check input {
        width: 16px;
        height: 16px;
    }

    .ao-form-foot {
        justify-content: space-between;
        align-items: end;
        flex-wrap: wrap;
        border-top: 1px dashed var(--line);
        padding-top: 16px;
        margin-top: 18px;
    }

    .ao-foot-status {
        min-width: 240px;
    }

    .ao-subhead {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        margin: 24px 0 12px;
        padding-top: 20px;
        border-top: 1px solid var(--line);
    }

    .ao-subhead h4 {
        margin: 0;
        font-size: 16px;
        font-weight: 900;
    }

    .ao-btn-sm {
        padding: 9px 14px;
        font-size: 13px;
    }

    .ao-table {
        min-width: 760px;
    }

    .ao-big {
        font-family: Georgia, "Times New Roman", serif;
        font-size: 24px;
        font-weight: 600;
        line-height: 1.1;
    }

    .ao-link {
        color: var(--muted);
        font-size: 12px;
        margin-top: 3px;
        word-break: break-all;
    }

    .ao-snip {
        color: var(--muted);
        font-size: 12.5px;
        margin-top: 3px;
        max-width: 520px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ao-tag {
        display: inline-block;
        padding: 4px 9px;
        border-radius: 6px;
        background: #f1f5f9;
        border: 1px solid var(--line);
        font-weight: 800;
        font-size: 12px;
        color: #8b0c23;
    }

    .ao-note {
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 12px;
        padding: 14px 16px;
        color: #475569;
        font-size: 13.5px;
        line-height: 1.6;
    }

    .ao-video-row {
        margin-top: 14px;
    }

    .ao-help {
        color: var(--muted);
        font-size: 12px;
        margin-top: 5px;
    }

    /* ===== Frontend preview (looks like academic-overview.php) ===== */
    .ao-pv {
        border: 1px solid var(--line);
        border-radius: 14px;
        padding: 26px;
        background: #fff;
    }

    .ao-pv-sec {
        position: relative;
        padding: 22px 0;
        border-bottom: 1px dashed #e2e8f0;
    }

    .ao-pv-sec:last-child {
        border-bottom: 0;
    }

    .ao-pv-sec.off {
        opacity: .38;
    }

    .ao-pv-sec.off::before {
        content: "Hidden on website";
        position: absolute;
        right: 0;
        top: 10px;
        background: #fee2e2;
        color: #991b1b;
        font-size: 11px;
        font-weight: 900;
        padding: 3px 9px;
        border-radius: 999px;
    }

    .ao-pv-serif {
        font-family: Georgia, "Times New Roman", serif;
        font-weight: 500;
        color: #111;
        letter-spacing: -.01em;
    }

    .ao-pv-intro {
        display: grid;
        grid-template-columns: 1fr 2fr;
        gap: 24px;
        align-items: center;
        margin-bottom: 16px;
    }

    .ao-pv-intro h2 {
        font-size: 30px;
        margin: 0;
        padding-right: 20px;
        border-right: 1px solid #e5e7eb;
    }

    .ao-pv p {
        color: #5b6472;
        font-size: 14px;
        line-height: 1.65;
        margin: 0;
    }

    .ao-pv-wide {
        width: 100%;
        height: 200px;
        object-fit: cover;
        display: block;
    }

    .ao-pv-stats {
        background: #8b0c23;
        color: #fff;
        display: flex;
        justify-content: space-around;
        gap: 16px;
        padding: 22px 18px;
        margin: 0 6%;
    }

    .ao-pv-stats div {
        flex: 1;
        padding: 0 16px;
        border-left: 1px solid rgba(255, 255, 255, .25);
    }

    .ao-pv-stats div:first-child {
        border-left: 0;
    }

    .ao-pv-stats b {
        display: block;
        font-family: Georgia, "Times New Roman", serif;
        font-size: 30px;
        font-weight: 500;
        line-height: 1.1;
        margin-bottom: 6px;
    }

    .ao-pv-stats span {
        font-size: 13px;
        font-weight: 600;
    }

    .ao-pv-row {
        display: grid;
        grid-template-columns: 7fr 5fr;
        gap: 28px;
        align-items: center;
    }

    .ao-pv-row.rev {
        grid-template-columns: 5fr 7fr;
    }

    .ao-pv-row img {
        width: 100%;
        height: 240px;
        object-fit: cover;
        display: block;
    }

    .ao-pv-row h4 {
        font-size: 24px;
        margin: 0 0 8px;
    }

    .ao-pv-list a {
        display: flex;
        justify-content: space-between;
        gap: 10px;
        color: #8b0c23;
        font-weight: 700;
        font-size: 13.5px;
        padding: 9px 0;
        border-bottom: 1px solid #e5e7eb;
        text-decoration: none;
    }

    .ao-pv-btn {
        display: inline-block;
        margin-top: 12px;
        color: #8b0c23;
        font-weight: 700;
        font-size: 13.5px;
        border-bottom: 2px solid #8b0c23;
        padding-bottom: 2px;
    }

    .ao-pv-item + .ao-pv-item {
        margin-top: 16px;
    }

    .ao-pv-tour {
        text-align: center;
    }

    .ao-pv-tour h2 {
        font-size: 30px;
        margin: 0 0 14px;
    }

    .ao-pv-video {
        position: relative;
        margin-bottom: 14px;
    }

    .ao-pv-video img {
        width: 100%;
        height: 220px;
        object-fit: cover;
        display: block;
    }

    .ao-pv-video i {
        position: absolute;
        left: 50%;
        top: 50%;
        transform: translate(-50%, -50%);
        width: 58px;
        height: 58px;
        border-radius: 50%;
        border: 2px solid #fff;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
    }

    .ao-pv-tour p {
        max-width: 640px;
        margin: 0 auto;
    }

    @media (max-width: 900px) {
        .ao-pv-intro,
        .ao-pv-row,
        .ao-pv-row.rev {
            grid-template-columns: 1fr;
        }

        .ao-pv-intro h2 {
            border-right: 0;
        }

        .ao-pv-stats {
            flex-direction: column;
            margin: 0;
        }

        .ao-pv-stats div {
            border-left: 0;
        }
    }

    .main-panel .content-wrapper {
        padding-left: 12px !important;
        padding-right: 12px !important;
    }
</style>

</head>
<body>
  <div class="container-scroller">
    <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
      <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
        <a class="navbar-brand brand-logo me-5" href="index.php">
          <img src="images/nexora-logo.png" class="me-2" alt="logo"/>
        </a>
        <a class="navbar-brand brand-logo-mini" href="index.php">
          <img src="images/logo-mini.png" alt="logo"/>
        </a>
      </div>

      <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
        <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
          <span class="fa-solid fa-bars"></span>
        </button>
        <ul class="navbar-nav navbar-nav-right">
          <li class="nav-item nav-profile dropdown">
            <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="profileDropdown">
            </div>
          </li>
        </ul>
        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas">
          <span class="fa-solid fa-bars"></span>
        </button>
      </div>
    </nav>

    <div class="container-fluid page-body-wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/partials/sidebar.php'; ?>

      <div class="main-panel">
        <div class="content-wrapper">
          <div class="ao">

            <!-- ===== Header ===== -->
            <div class="ao-card">
              <div class="ao-top">
                <div>
                  <h1><i class="fa-solid fa-book-open-reader"></i> Academic Overview</h1>
                </div>
                <?php if (!$aoDbError): ?>
                <div class="ao-actions">
                  <a class="ao-btn ao-btn-light" href="../academic-overview.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View Page</a>
                  <form method="post" onsubmit="return confirm('Reset the whole Academic Overview page to the default text, images, fun facts, programs and items (5 languages)? Your current content will be replaced.');">
                    <?= ao_csrf_field() ?>
                    <input type="hidden" name="action" value="reset_all">
                    <button type="submit" class="ao-btn ao-btn-danger"><i class="fa-solid fa-rotate-left"></i> Reset Default</button>
                  </form>
                </div>
                <?php endif; ?>
              </div>

              <?php if ($aoFlash): ?>
                <div class="ao-alert <?= $aoFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="alert">
                  <i class="fa-solid <?= $aoFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                  <?= ao_e($aoFlash['text']) ?>
                  <button type="button" class="ao-alert-x" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
                </div>
              <?php endif; ?>
              <?php if ($aoDbError): ?>
                <div class="ao-alert err"><i class="fa-solid fa-database"></i> <?= ao_e($aoDbError) ?></div>
              <?php else: ?>
                <nav class="ao-jump" aria-label="Sections">
                  <?php $aoN = 0; foreach ($AO_SECTIONS as $k => $s): $aoN++; ?>
                    <a class="ao-jump-link" href="#sec-<?= $k ?>"><span class="ao-dot <?= ao_on($aoSet, $k) ? 'on' : 'off' ?>"></span><?= $aoN ?>. <?= ao_e($s['name']) ?></a>
                  <?php endforeach; ?>
                  <a class="ao-jump-link" href="#sec-preview"><i class="fa-solid fa-eye"></i> Preview</a>
                </nav>
              <?php endif; ?>
            </div>

            <?php if (!$aoDbError): ?>

            <!-- ===== 1) Intro ===== -->
            <form method="post" enctype="multipart/form-data" class="ao-card ao-lang-scope" id="sec-intro">
              <?= ao_csrf_field() ?>
              <input type="hidden" name="action" value="section_save">
              <input type="hidden" name="section" value="intro">
              <?= ao_section_head(1, 'intro', 'fa-book-open', '', $aoSet, ['intro_title', 'intro_desc']) ?>
                <?= ao_lang_tabs() ?>
              <div class="ao-split">
                <div>
                  <label>Title <span class="ao-req">*</span> <span class="ao-lang-name" data-ao-lang-name></span></label>
                  <?= ao_lang_input('intro_title', ao_row_langs($aoSet, 'intro_title'), 255, 'Academic Overview') ?>
                  <label class="ao-mt">Description</label>
                  <?= ao_lang_textarea('intro_desc', ao_row_langs($aoSet, 'intro_desc'), 5000, 'This distinguished university of arts, sciences and professional studies...', 6) ?>
                </div>
                <?= ao_image_field('intro_image', $aoSet, 'Wide picture', 'Best size 1600 × 700') ?>
              </div>
              <?= ao_section_foot('intro', $aoSet, 'Save Intro') ?>
            </form>

            <!-- ===== 2) Fun facts ===== -->
            <div class="ao-card" id="sec-stats">
              <?= ao_section_head(
                    2, 'stats', 'fa-chart-simple', '',
                    $aoSet,
                    [],
                    '<button type="button" class="ao-btn ao-btn-primary ao-btn-sm" data-ao-open="aoStatModal" data-ao-title="Add Fun Fact" data-ao-fill="'
                    . ao_attr_json(['sort_order' => ao_next_order($aoStats), 'status' => 'Active'])
                    . '"><i class="fa-solid fa-plus"></i> Add Fun Fact</button>'
                ) ?>
              <div class="ao-tablewrap">
                <table class="ao-table">
                  <thead>
                    <tr>
                      <th style="width:50px">#</th>
                      <th style="width:170px">Number</th>
                      <th>Text</th>
                      <th style="width:80px">Order</th>
                      <th style="width:120px">Status</th>
                      <th style="width:110px">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!$aoStats): ?><tr class="ao-empty"><td colspan="6">No fun fact yet. Click <b>Add Fun Fact</b>.</td></tr><?php endif; ?>
                    <?php foreach ($aoStats as $i => $it): ?>
                      <tr>
                        <td><?= $i + 1 ?></td>
                        <td><span class="ao-big"><?= ao_e($it['value_en']) ?></span></td>
                        <td><b><?= ao_e($it['text_en']) ?></b><?= ao_chips($it, ['value', 'text']) ?></td>
                        <td><?= (int)$it['sort_order'] ?></td>
                        <td><?= ao_toggle_form('stat', $it['id'], $it['status']) ?></td>
                        <td><?= ao_item_actions('aoStatModal', 'Edit Fun Fact', ao_item_fill($it, ['value', 'text']), 'stat', $it['id'], $it['value_en'] . ' — ' . $it['text_en']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <form method="post">
                <?= ao_csrf_field() ?>
                <input type="hidden" name="action" value="section_save">
                <input type="hidden" name="section" value="stats">
                <?= ao_section_foot('stats', $aoSet, 'Save Fun Facts') ?>
              </form>
            </div>

            <!-- ===== 3) Undergraduate + 4) Graduate Education ===== -->
            <?php
                $aoRowsCfg = [
                    'ug' => ['undergraduate', 3, 'fa-user-graduate', '', 'Undergraduate Education', 'undergraduate-programs.php'],
                    'gr' => ['graduate', 4, 'fa-graduation-cap', '', 'Graduate Education', 'graduate-programs.php'],
                ];
                foreach ($aoRowsCfg as $sk => [$aoLevel, $aoNum, $aoIcon, $aoHint, $aoPh, $aoBtnPh]):
                    $aoList = $aoPrograms[$aoLevel];
                ?>
            <div class="ao-card" id="sec-<?= $sk ?>">
              <form method="post" enctype="multipart/form-data" class="ao-lang-scope">
                <?= ao_csrf_field() ?>
                <input type="hidden" name="action" value="section_save">
                <input type="hidden" name="section" value="<?= $sk ?>">
                <?= ao_section_head($aoNum, $sk, $aoIcon, $aoHint, $aoSet, [$sk . '_title', $sk . '_desc', $sk . '_btn']) ?>
                <?= ao_lang_tabs() ?>
                <div class="ao-split">
                  <div>
                    <label>Title <span class="ao-req">*</span> <span class="ao-lang-name" data-ao-lang-name></span></label>
                    <?= ao_lang_input($sk . '_title', ao_row_langs($aoSet, $sk . '_title'), 255, $aoPh) ?>
                    <label class="ao-mt">Description</label>
                    <?= ao_lang_textarea($sk . '_desc', ao_row_langs($aoSet, $sk . '_desc'), 5000, '', 4) ?>
                    <div class="ao-grid-2 ao-mt">
                      <div>
                        <label>Button text <span class="ao-lang-name" data-ao-lang-name></span></label>
                        <?= ao_lang_input($sk . '_btn', ao_row_langs($aoSet, $sk . '_btn'), 100, 'View All Program', false) ?>
                      </div>
                      <div>
                        <label>Button link</label>
                        <input type="text" class="ao-input" name="<?= $sk ?>_btn_url" list="aoPages" maxlength="255" value="<?= ao_e($aoSet[$sk . '_btn_url'] ?? '') ?>" placeholder="<?= ao_e($aoBtnPh) ?>">
                      </div>
                    </div>
                  </div>
                  <?= ao_image_field($sk . '_image', $aoSet, 'Picture', 'Best size 900 × 640') ?>
                </div>
                <?= ao_section_foot($sk, $aoSet, 'Save ' . $AO_SECTIONS[$sk]['name']) ?>
              </form>

              <div class="ao-subhead">
                <div>
                  <h4><i class="fa-solid fa-list"></i> Program list</h4>
                </div>
                <button type="button" class="ao-btn ao-btn-primary ao-btn-sm" data-ao-open="aoProgramModal" data-ao-title="Add Program"
                        data-ao-fill="<?= ao_attr_json(['level' => $aoLevel, 'sort_order' => ao_next_order($aoList), 'status' => 'Active']) ?>">
                  <i class="fa-solid fa-plus"></i> Add Program
                </button>
              </div>
              <div class="ao-tablewrap">
                <table class="ao-table">
                  <thead>
                    <tr>
                      <th style="width:50px">#</th>
                      <th>Program name</th>
                      <th style="width:120px">Badge</th>
                      <th style="width:80px">Order</th>
                      <th style="width:120px">Status</th>
                      <th style="width:110px">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!$aoList): ?><tr class="ao-empty"><td colspan="6">No program yet. Click <b>Add Program</b>.</td></tr><?php endif; ?>
                    <?php foreach ($aoList as $i => $it): ?>
                      <tr>
                        <td><?= $i + 1 ?></td>
                        <td>
                          <b><?= ao_e($it['name_en']) ?></b>
                          <div class="ao-link"><i class="fa-solid fa-link"></i> <?= ao_e($it['link_url'] !== '' ? $it['link_url'] : '(no link)') ?></div>
                          <?= ao_chips($it, ['name', 'badge']) ?>
                        </td>
                        <td><?= $it['badge_en'] !== '' ? '<span class="ao-tag">' . ao_e($it['badge_en']) . '</span>' : '<span class="ao-muted">—</span>' ?></td>
                        <td><?= (int)$it['sort_order'] ?></td>
                        <td><?= ao_toggle_form('program', $it['id'], $it['status']) ?></td>
                        <td><?= ao_item_actions('aoProgramModal', 'Edit Program', ao_item_fill($it, ['name', 'badge'], ['level', 'link_url']), 'program', $it['id'], $it['name_en']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
            <?php endforeach; ?>

            <!-- ===== 5) Lifelong Learning / Professional Development ===== -->
            <div class="ao-card" id="sec-learn">
              <form method="post" enctype="multipart/form-data">
                <?= ao_csrf_field() ?>
                <input type="hidden" name="action" value="section_save">
                <input type="hidden" name="section" value="learn">
                <?= ao_section_head(5, 'learn', 'fa-lightbulb', 'Picture on the left · the items below are stacked on the right (Lifelong Learning, Professional Development...)', $aoSet) ?>
                <div class="ao-split">                  
                    <div class="ao-note">
                        <b>What does this row contain?</b><br>
                        A picture appears on the left, while the following items are displayed vertically on the right. Each item includes a title, a short description, and a button.
                        If the button link is empty, clicking the button will do nothing. If the button text is empty, the button will not be displayed.
                    </div>
                  <?= ao_image_field('learn_image', $aoSet, 'Picture', 'Best size 900 × 640') ?>
                </div>
                <?= ao_section_foot('learn', $aoSet, 'Save Lifelong Learning') ?>
              </form>

              <div class="ao-subhead">
                <div>
                  <h4><i class="fa-solid fa-list-check"></i> Items</h4>
                </div>
                <button type="button" class="ao-btn ao-btn-primary ao-btn-sm" data-ao-open="aoLearnModal" data-ao-title="Add Item"
                        data-ao-fill="<?= ao_attr_json(['sort_order' => ao_next_order($aoLearning), 'status' => 'Active']) ?>">
                  <i class="fa-solid fa-plus"></i> Add Item
                </button>
              </div>
              <div class="ao-tablewrap">
                <table class="ao-table">
                  <thead>
                    <tr>
                      <th style="width:50px">#</th>
                      <th>Title &amp; description</th>
                      <th style="width:230px">Button</th>
                      <th style="width:80px">Order</th>
                      <th style="width:120px">Status</th>
                      <th style="width:110px">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!$aoLearning): ?><tr class="ao-empty"><td colspan="6">No item yet. Click <b>Add Item</b>.</td></tr><?php endif; ?>
                    <?php foreach ($aoLearning as $i => $it): ?>
                      <tr>
                        <td><?= $i + 1 ?></td>
                        <td>
                          <b><?= ao_e($it['title_en']) ?></b>
                          <?php if (trim((string)$it['desc_en']) !== ''): ?><div class="ao-snip" title="<?= ao_e($it['desc_en']) ?>"><?= ao_e($it['desc_en']) ?></div><?php endif; ?>
                          <?= ao_chips($it, ['title', 'desc', 'btn_text']) ?>
                        </td>
                        <td>
                          <?= $it['btn_text_en'] !== '' ? ao_e($it['btn_text_en']) : '<span class="ao-muted">No button</span>' ?>
                          <div class="ao-link"><i class="fa-solid fa-link"></i> <?= ao_e($it['btn_url'] !== '' ? $it['btn_url'] : '(no link)') ?></div>
                        </td>
                        <td><?= (int)$it['sort_order'] ?></td>
                        <td><?= ao_toggle_form('learn', $it['id'], $it['status']) ?></td>
                        <td><?= ao_item_actions('aoLearnModal', 'Edit Item', ao_item_fill($it, ['title', 'desc', 'btn_text'], ['btn_url']), 'learn', $it['id'], $it['title_en']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- ===== 6) Campus tour ===== -->
            <form method="post" enctype="multipart/form-data" class="ao-card ao-lang-scope" id="sec-tour">
              <?= ao_csrf_field() ?>
              <input type="hidden" name="action" value="section_save">
              <input type="hidden" name="section" value="tour">
              <?= ao_section_head(6, 'tour', 'fa-circle-play', 'Title, video with a cover picture, text under it and a button', $aoSet, ['tour_title', 'tour_desc', 'tour_btn']) ?>
              <?= ao_lang_tabs() ?>
              <div class="ao-split">
                <div>
                  <label>Title <span class="ao-req">*</span> <span class="ao-lang-name" data-ao-lang-name></span></label>
                  <?= ao_lang_input('tour_title', ao_row_langs($aoSet, 'tour_title'), 255, 'Our Campus Tour') ?>
                  <label class="ao-mt">Description</label>
                  <?= ao_lang_textarea('tour_desc', ao_row_langs($aoSet, 'tour_desc'), 5000, '', 5) ?>
                  <div class="ao-grid-2 ao-mt">
                    <div>
                      <label>Button text <span class="ao-lang-name" data-ao-lang-name></span></label>
                      <?= ao_lang_input('tour_btn', ao_row_langs($aoSet, 'tour_btn'), 100, 'Visit Campus', false) ?>
                    </div>
                    <div>
                      <label>Button link</label>
                      <input type="text" class="ao-input" name="tour_btn_url" list="aoPages" maxlength="255" value="<?= ao_e($aoSet['tour_btn_url'] ?? '') ?>" placeholder="campus-life.php">
                    </div>
                  </div>
                  <div class="ao-video-row">
                    <label><i class="fa-brands fa-youtube" style="color:#dc2626"></i> Video link</label>
                    <input type="url" class="ao-input" name="tour_video_url" maxlength="255" value="<?= ao_e($aoSet['tour_video_url'] ?? '') ?>" placeholder="https://www.youtube.com/watch?v=...">
                    <div class="ao-help">YouTube বা Vimeo link · play button এ click করলে popup এ চলবে · খালি রাখলে play button দেখাবে না</div>
                  </div>
                </div>
                <?= ao_image_field('tour_image', $aoSet, 'Video cover picture', 'Best size 1600 × 640') ?>
              </div>
              <?= ao_section_foot('tour', $aoSet, 'Save Campus Tour') ?>
            </form>

            <!-- ===== Frontend preview ===== -->
            <div class="ao-card ao-lang-scope" id="sec-preview">
              <div class="ao-head">
                <div>
                  <h3><i class="fa-solid fa-eye"></i> Frontend Preview</h3>
                </div>
              </div>
              <?= ao_lang_tabs() ?>
              <?php foreach ($AO_LANG_LIST as $l => $lname):
                $pvStats = ao_active($aoStats);
                $pvLearn = ao_active($aoLearning);
              ?>
                <div class="ao-pv" data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                  <div class="ao-pv-sec <?= ao_on($aoSet, 'intro') ? '' : 'off' ?>">
                    <div class="ao-pv-intro">
                      <h2 class="ao-pv-serif"><?= ao_e(ao_t($aoSet, 'intro_title', $l)) ?></h2>
                      <p><?= nl2br(ao_e(ao_t($aoSet, 'intro_desc', $l))) ?></p>
                    </div>
                    <img class="ao-pv-wide" src="<?= ao_e(ao_img_src($aoSet['intro_image'] ?? '')) ?>" alt="">
                  </div>

                  <div class="ao-pv-sec <?= ao_on($aoSet, 'stats') ? '' : 'off' ?>">
                    <div class="ao-pv-stats">
                      <?php foreach ($pvStats as $it): ?>
                        <div><b><?= ao_e(ao_t($it, 'value', $l)) ?></b><span><?= ao_e(ao_t($it, 'text', $l)) ?></span></div>
                      <?php endforeach; ?>
                      <?php if (!$pvStats): ?><div><span>No active fun fact.</span></div><?php endif; ?>
                    </div>
                  </div>

                  <?php foreach (['ug' => 'undergraduate', 'gr' => 'graduate'] as $sk => $aoLevel):
                    $pvText = '<div><h4 class="ao-pv-serif">' . ao_e(ao_t($aoSet, $sk . '_title', $l)) . '</h4>'
                      . '<p>' . nl2br(ao_e(ao_t($aoSet, $sk . '_desc', $l))) . '</p><div class="ao-pv-list">';
                    foreach (ao_active($aoPrograms[$aoLevel]) as $it) {
                        $pvText .= '<a><span>' . ao_e(ao_t($it, 'name', $l)) . '</span><span>' . ao_e(ao_t($it, 'badge', $l)) . '</span></a>';
                    }
                    $pvText .= '</div>' . (ao_t($aoSet, $sk . '_btn', $l) !== '' ? '<span class="ao-pv-btn">' . ao_e(ao_t($aoSet, $sk . '_btn', $l)) . ' ↗</span>' : '') . '</div>';
                    $pvImg = '<img src="' . ao_e(ao_img_src($aoSet[$sk . '_image'] ?? '')) . '" alt="">';
                  ?>
                    <div class="ao-pv-sec <?= ao_on($aoSet, $sk) ? '' : 'off' ?>">
                      <div class="ao-pv-row <?= $sk === 'gr' ? 'rev' : '' ?>"><?= $sk === 'gr' ? $pvText . $pvImg : $pvImg . $pvText ?></div>
                    </div>
                  <?php endforeach; ?>

                  <div class="ao-pv-sec <?= ao_on($aoSet, 'learn') ? '' : 'off' ?>">
                    <div class="ao-pv-row">
                      <img src="<?= ao_e(ao_img_src($aoSet['learn_image'] ?? '')) ?>" alt="">
                      <div>
                        <?php foreach ($pvLearn as $it): ?>
                          <div class="ao-pv-item">
                            <h4 class="ao-pv-serif"><?= ao_e(ao_t($it, 'title', $l)) ?></h4>
                            <p><?= nl2br(ao_e(ao_t($it, 'desc', $l))) ?></p>
                            <?php if (ao_t($it, 'btn_text', $l) !== ''): ?><span class="ao-pv-btn"><?= ao_e(ao_t($it, 'btn_text', $l)) ?> ↗</span><?php endif; ?>
                          </div>
                        <?php endforeach; ?>
                        <?php if (!$pvLearn): ?><p>No active item.</p><?php endif; ?>
                      </div>
                    </div>
                  </div>

                  <div class="ao-pv-sec ao-pv-tour <?= ao_on($aoSet, 'tour') ? '' : 'off' ?>">
                    <h2 class="ao-pv-serif"><?= ao_e(ao_t($aoSet, 'tour_title', $l)) ?></h2>
                    <div class="ao-pv-video">
                      <img src="<?= ao_e(ao_img_src($aoSet['tour_image'] ?? '')) ?>" alt="">
                      <?php if (trim((string)($aoSet['tour_video_url'] ?? '')) !== ''): ?><i class="fa-solid fa-play"></i><?php endif; ?>
                    </div>
                    <p><?= nl2br(ao_e(ao_t($aoSet, 'tour_desc', $l))) ?></p>
                    <?php if (ao_t($aoSet, 'tour_btn', $l) !== ''): ?><span class="ao-pv-btn"><?= ao_e(ao_t($aoSet, 'tour_btn', $l)) ?> ↗</span><?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <datalist id="aoPages"><?php foreach ($AO_PAGES as $pg): ?><option value="<?= ao_e($pg) ?>"><?php endforeach; ?></datalist>
            <?php endif; ?>
          </div>
        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->

  <?php if (!$aoDbError): ?>
  <!-- ===== Modal: fun fact ===== -->
  <div class="ao-backdrop" id="aoStatModal" aria-hidden="true">
    <div class="ao-modal ao-modal-md ao" role="dialog" aria-modal="true">
      <form method="post" class="ao-lang-scope">
        <?= ao_csrf_field() ?>
        <input type="hidden" name="action" value="item_save">
        <input type="hidden" name="type" value="stat">
        <input type="hidden" name="id" value="">
        <div class="ao-modal-h">
          <div>
            <h3 data-ao-modal-title>Add Fun Fact</h3>
          </div>
          <button type="button" class="ao-x" data-ao-close aria-label="Close">&times;</button>
        </div>
        <div class="ao-modal-b">
          <?= ao_lang_tabs() ?>
          <label>Big number <span class="ao-req">*</span> <span class="ao-lang-name" data-ao-lang-name></span></label>
          <?= ao_lang_input('value', [], 100, '90%') ?>
          <label class="ao-mt">Text under the number <span class="ao-req">*</span></label>
          <?= ao_lang_input('text', [], 255, 'Post-Graduation Success Rate') ?>
          <div class="ao-grid-2 ao-mt">
            <div>
              <label>Order <span class="ao-req">*</span></label>
              <input type="number" class="ao-input" name="sort_order" min="1" value="1" required>
            </div>
            <div>
              <label>Status <span class="ao-req">*</span></label>
              <select class="ao-select" name="status"><option value="Active">Active</option><option value="Inactive">Inactive</option></select>
            </div>
          </div>
        </div>
        <div class="ao-modal-f">
          <button type="button" class="ao-btn ao-btn-light" data-ao-close>Cancel</button>
          <button type="submit" class="ao-btn ao-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ===== Modal: program ===== -->
  <div class="ao-backdrop" id="aoProgramModal" aria-hidden="true">
    <div class="ao-modal ao-modal-md ao" role="dialog" aria-modal="true">
      <form method="post" class="ao-lang-scope">
        <?= ao_csrf_field() ?>
        <input type="hidden" name="action" value="item_save">
        <input type="hidden" name="type" value="program">
        <input type="hidden" name="id" value="">
        <div class="ao-modal-h">
          <div>
            <h3 data-ao-modal-title>Add Program</h3>
          </div>
          <button type="button" class="ao-x" data-ao-close aria-label="Close">&times;</button>
        </div>
        <div class="ao-modal-b">
          <?= ao_lang_tabs() ?>
          <label>Program name <span class="ao-req">*</span> <span class="ao-lang-name" data-ao-lang-name></span></label>
          <?= ao_lang_input('name', [], 255, 'B.Sc. in Computer Science & Engineering') ?>
          <label class="ao-mt">Short badge (right side)</label>
          <?= ao_lang_input('badge', [], 50, 'B.Sc', false) ?>
          <div class="ao-grid-2 ao-mt">
            <div>
              <label>Shown under <span class="ao-req">*</span></label>
              <select class="ao-select" name="level">
                <?php foreach ($AO_LEVELS as $k => $v): ?><option value="<?= $k ?>"><?= ao_e($v) ?> Education</option><?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Link</label>
              <input type="text" class="ao-input" name="link_url" list="aoPages" maxlength="255" placeholder="department-cse.php">
            </div>
            <div>
              <label>Order <span class="ao-req">*</span></label>
              <input type="number" class="ao-input" name="sort_order" min="1" value="1" required>
            </div>
            <div>
              <label>Status <span class="ao-req">*</span></label>
              <select class="ao-select" name="status"><option value="Active">Active</option><option value="Inactive">Inactive</option></select>
            </div>
          </div>
        </div>
        <div class="ao-modal-f">
          <button type="button" class="ao-btn ao-btn-light" data-ao-close>Cancel</button>
          <button type="submit" class="ao-btn ao-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ===== Modal: lifelong learning item ===== -->
  <div class="ao-backdrop" id="aoLearnModal" aria-hidden="true">
    <div class="ao-modal ao" role="dialog" aria-modal="true">
      <form method="post" class="ao-lang-scope">
        <?= ao_csrf_field() ?>
        <input type="hidden" name="action" value="item_save">
        <input type="hidden" name="type" value="learn">
        <input type="hidden" name="id" value="">
        <div class="ao-modal-h">
          <div>
            <h3 data-ao-modal-title>Add Item</h3>
          </div>
          <button type="button" class="ao-x" data-ao-close aria-label="Close">&times;</button>
        </div>
        <div class="ao-modal-b">
          <?= ao_lang_tabs() ?>
          <label>Title <span class="ao-req">*</span> <span class="ao-lang-name" data-ao-lang-name></span></label>
          <?= ao_lang_input('title', [], 255, 'Lifelong Learning') ?>
          <label class="ao-mt">Description</label>
          <?= ao_lang_textarea('desc', [], 2000, 'Nexora offers a wide range of programs...', 4) ?>
          <label class="ao-mt">Button text</label>
          <?= ao_lang_input('btn_text', [], 100, 'Nexora Undergraduate', false) ?>
          <div class="ao-grid-2 ao-mt">
            <div>
              <label>Button link</label>
              <input type="text" class="ao-input" name="btn_url" list="aoPages" maxlength="255" placeholder="undergraduate-programs.php">
            </div>
            <div>
              <label>Order <span class="ao-req">*</span></label>
              <input type="number" class="ao-input" name="sort_order" min="1" value="1" required>
            </div>
            <div>
              <label>Status <span class="ao-req">*</span></label>
              <select class="ao-select" name="status"><option value="Active">Active</option><option value="Inactive">Inactive</option></select>
            </div>
          </div>
        </div>
        <div class="ao-modal-f">
          <button type="button" class="ao-btn ao-btn-light" data-ao-close>Cancel</button>
          <button type="submit" class="ao-btn ao-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ===== Modal: delete ===== -->
  <div class="ao-backdrop" id="aoDelModal" aria-hidden="true">
    <div class="ao-modal ao-modal-sm ao" role="dialog" aria-modal="true">
      <form method="post">
        <?= ao_csrf_field() ?>
        <input type="hidden" name="action" value="item_delete">
        <input type="hidden" name="type" value="">
        <input type="hidden" name="id" value="">
        <div class="ao-modal-h">
          <h3>Delete</h3>
          <button type="button" class="ao-x" data-ao-close aria-label="Close">&times;</button>
        </div>
        <div class="ao-modal-b">
          আপনি কি নিশ্চিত? এটি website থেকে মুছে যাবে।
          <div style="margin-top:8px;font-weight:800" data-ao-text></div>
        </div>
        <div class="ao-modal-f">
          <button type="button" class="ao-btn ao-btn-light" data-ao-close>Cancel</button>
          <button type="submit" class="ao-btn ao-btn-danger"><i class="fa-solid fa-trash"></i> Delete</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <script src="vendors/base/vendor.bundle.base.js"></script>
  <script src="vendors/chart.js/Chart.min.js"></script>
  <script src="js/jquery.cookie.js" type="text/javascript"></script>
  <script src="js/off-canvas.js"></script>
  <script src="js/hoverable-collapse.js"></script>
  <script src="js/template.js"></script>
  <script src="js/todolist.js"></script>
  <script src="js/dashboard.js"></script>
  <script src="js/bootstrap.bundle.min.js"></script>

  <script>
  document.addEventListener("DOMContentLoaded", function () {
    const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

    toggleLinks.forEach(function (link) {
      link.addEventListener("click", function (e) {
        e.preventDefault();

        const targetSelector = this.getAttribute("href");
        const targetMenu = document.querySelector(targetSelector);

        if (!targetMenu) return;

        const isOpen = targetMenu.classList.contains("show");

        document.querySelectorAll('#sidebar .submenu.show').forEach(function (menu) {
          if (menu !== targetMenu) {
            menu.classList.remove("show");
          }
        });

        document.querySelectorAll('#sidebar .menu-toggle').forEach(function (item) {
          if (item !== link) {
            item.setAttribute("aria-expanded", "false");
          }
        });

        if (isOpen) {
          targetMenu.classList.remove("show");
          this.setAttribute("aria-expanded", "false");
        } else {
          targetMenu.classList.add("show");
          this.setAttribute("aria-expanded", "true");
        }
      });
    });
  });
</script>
  <script>
    /* Academic Overview admin: language tabs, modals, image previews */
    (function () {
      "use strict";
      const $ = (sel, root) => (root || document).querySelector(sel);
      const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
      const LANG_NAMES = { en: "English", bn: "বাংলা", fr: "Français", es: "Español", ru: "Русский" };

      /* ---------- Language tabs (each form / modal / preview has its own) ---------- */
      function setLang(scope, lang) {
        if (!scope) return;
        $$(".ao-lang-tab", scope).forEach(t => { if (t.closest(".ao-lang-scope") === scope) t.classList.toggle("active", t.dataset.lang === lang); });
        $$("[data-lang-pane]", scope).forEach(p => { if (p.closest(".ao-lang-scope") === scope) p.hidden = p.dataset.langPane !== lang; });
        $$("[data-ao-lang-name]", scope).forEach(n => { n.textContent = "(" + (LANG_NAMES[lang] || lang) + ")"; });
      }
      document.addEventListener("click", function (e) {
        const tab = e.target.closest(".ao-lang-tab");
        if (tab) setLang(tab.closest(".ao-lang-scope"), tab.dataset.lang);
      });
      /* A required English field on a hidden tab: switch to that tab so the browser can show the message. */
      document.addEventListener("invalid", function (e) {
        const pane = e.target.closest ? e.target.closest("[data-lang-pane]") : null;
        if (pane && pane.hidden) setLang(pane.closest(".ao-lang-scope"), pane.dataset.langPane);
      }, true);
      $$(".ao-lang-scope").forEach(s => setLang(s, "en"));

      /* ---------- Modals ---------- */
      function openModal(id, opener) {
        const m = document.getElementById(id);
        if (!m) return;
        let fill = {};
        try { fill = JSON.parse(opener.dataset.aoFill || "{}"); } catch (err) { fill = {}; }
        const form = $("form", m);
        form.reset();
        $$('input[type="hidden"]', form).forEach(h => { if (h.name !== "csrf") h.value = h.defaultValue; });
        Object.keys(fill).forEach(k => {
          if (k.indexOf("__") === 0) return;
          $$('[name="' + k + '"]', m).forEach(el => { el.value = fill[k] === null ? "" : fill[k]; });
        });
        const title = $("[data-ao-modal-title]", m);
        if (title && opener.dataset.aoTitle) title.textContent = opener.dataset.aoTitle;
        const text = $("[data-ao-text]", m);
        if (text) text.textContent = fill.__text || "";
        $$(".ao-lang-scope", m).forEach(s => setLang(s, "en"));
        m.classList.add("show");
        m.setAttribute("aria-hidden", "false");
        document.body.classList.add("ao-modal-open");
        const first = $("input:not([type=hidden]):not([hidden]), select", m);
        if (first) setTimeout(() => first.focus(), 60);
      }
      function closeModal(m) {
        if (!m) return;
        m.classList.remove("show");
        m.setAttribute("aria-hidden", "true");
        if (!$(".ao-backdrop.show")) document.body.classList.remove("ao-modal-open");
      }
      document.addEventListener("click", function (e) {
        const opener = e.target.closest("[data-ao-open]");
        if (opener) { e.preventDefault(); openModal(opener.dataset.aoOpen, opener); return; }
        const closer = e.target.closest("[data-ao-close]");
        if (closer) { closeModal(closer.closest(".ao-backdrop")); return; }
        if (e.target.classList && e.target.classList.contains("ao-backdrop")) closeModal(e.target);
      });
      document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") $$(".ao-backdrop.show").forEach(closeModal);
      });

      /* ---------- Section images: live preview + "use the default image again" ---------- */
      $$(".ao-imgbox").forEach(function (box) {
        const img = $(".ao-img-prev", box), file = $("[data-ao-img]", box), def = $("[data-ao-img-default]", box);
        if (!img || !file) return;
        file.addEventListener("change", function () {
          const f = this.files && this.files[0];
          if (!f) { img.src = def && def.checked ? img.dataset.default : img.dataset.current; return; }
          if (["image/jpeg", "image/png", "image/webp"].indexOf(f.type) === -1 || f.size > 5 * 1024 * 1024) {
            alert("Please choose a JPG, PNG or WEBP image up to 5 MB.");
            this.value = "";
            img.src = def && def.checked ? img.dataset.default : img.dataset.current;
            return;
          }
          if (def) def.checked = false;
          img.src = URL.createObjectURL(f);
        });
        if (def) def.addEventListener("change", function () {
          if (this.checked) { file.value = ""; img.src = img.dataset.default; } else { img.src = img.dataset.current; }
        });
      });
    })();
  </script>
</body>

</html>

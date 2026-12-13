<?php

if (!function_exists('faculty_tr')) {
    function faculty_tr(array $row, string $field): string
    {
        $lang = $_SESSION['lang'] ?? 'en';
        $base = (string)($row[$field] ?? '');

        if ($lang === 'en' || empty($row['translations'])) {
            return $base;
        }

        static $cache = [];
        $raw = $row['translations'];
        $key = md5($raw);
        if (!isset($cache[$key])) {
            $dec = json_decode($raw, true);
            $cache[$key] = is_array($dec) ? $dec : [];
        }

        $val = $cache[$key][$lang][$field] ?? '';
        return (is_string($val) && trim($val) !== '') ? $val : $base;
    }
}

/*
 * Fixed labels (headings/buttons) in 5 languages.
 * Works even if includes/language.php has no such keys.
 */
if (!function_exists('faculty_label')) {
    function faculty_label(string $key): string
    {
        static $L = [
            'message_from_head' => [
                'en' => 'Message from Head',
                'bn' => 'বিভাগীয় প্রধানের বার্তা',
                'fr' => 'Message du directeur',
                'es' => 'Mensaje del director',
                'ru' => 'Обращение заведующего',
            ],
            'mission' => [
                'en' => 'Mission', 'bn' => 'মিশন', 'fr' => 'Mission', 'es' => 'Misión', 'ru' => 'Миссия',
            ],
            'vision' => [
                'en' => 'Vision', 'bn' => 'ভিশন', 'fr' => 'Vision', 'es' => 'Visión', 'ru' => 'Видение',
            ],
            'more_details' => [
                'en' => 'More Details',
                'bn' => 'আরও বিস্তারিত',
                'fr' => 'Plus de détails',
                'es' => 'Más detalles',
                'ru' => 'Подробнее',
            ],
            'faculty_details' => [
                'en' => 'Faculty Details', 'bn' => 'ফ্যাকাল্টি বিবরণ', 'fr' => 'Détails du professeur', 'es' => 'Detalles del profesor', 'ru' => 'Сведения о преподавателе',
            ],
            'biography' => [
                'en' => 'Biography', 'bn' => 'জীবনী', 'fr' => 'Biographie', 'es' => 'Biografía', 'ru' => 'Биография',
            ],
            'education' => [
                'en' => 'Education', 'bn' => 'শিক্ষাগত যোগ্যতা', 'fr' => 'Formation', 'es' => 'Formación académica', 'ru' => 'Образование',
            ],
            'expertise' => [
                'en' => 'Areas of Expertise', 'bn' => 'বিশেষজ্ঞতার ক্ষেত্র', 'fr' => 'Domaines d\'expertise', 'es' => 'Áreas de especialización', 'ru' => 'Области компетенции',
            ],
            'courses' => [
                'en' => 'Courses', 'bn' => 'কোর্সসমূহ', 'fr' => 'Cours', 'es' => 'Cursos', 'ru' => 'Курсы',
            ],
            'publications' => [
                'en' => 'Publications', 'bn' => 'প্রকাশনা', 'fr' => 'Publications', 'es' => 'Publicaciones', 'ru' => 'Публикации',
            ],
            'back_to_faculty' => [
                'en' => 'Back to Faculty', 'bn' => 'ফ্যাকাল্টি তালিকায় ফিরুন', 'fr' => 'Retour au corps professoral', 'es' => 'Volver al profesorado', 'ru' => 'Назад к списку преподавателей',
            ],
            'home' => [
                'en' => 'Home', 'bn' => 'হোম', 'fr' => 'Accueil', 'es' => 'Inicio', 'ru' => 'Главная',
            ],
            'faculty' => [
                'en' => 'Faculty', 'bn' => 'ফ্যাকাল্টি', 'fr' => 'Faculté', 'es' => 'Facultad', 'ru' => 'Факультет',
            ],
            'no_members' => [
                'en' => 'No faculty members found.',
                'bn' => 'কোনো ফ্যাকাল্টি সদস্য পাওয়া যায়নি।',
                'fr' => 'Aucun membre du corps professoral trouvé.',
                'es' => 'No se encontraron miembros del profesorado.',
                'ru' => 'Преподаватели не найдены.',
            ],
        ];
        $lg = $_SESSION['lang'] ?? 'en';
        return $L[$key][$lg] ?? $L[$key]['en'] ?? $key;
    }
}

/* Split a multi-line text field into a clean array of non-empty lines. */
if (!function_exists('faculty_lines')) {
    function faculty_lines(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) as $l) {
            $l = trim($l);
            if ($l !== '') $out[] = $l;
        }
        return $out;
    }
}


/*
 * Breadcrumb banner of a faculty/department page (table: faculty_page_banners, see faculty_banner.sql).
 * Returns ['image' => path, 'home' => "Home" word, 'label' => "Faculty" word, 'title' => big heading].
 * Everything falls back safely when the table / row / image is missing.
 *   image : uploaded banner  ->  assets/images/banner/breadcrumb-{dept}.{jpg|jpeg|png|webp}  ->  $default
 *   label : DB (per language) ->  built-in "Faculty" label
 *   title : DB (per language) ->  faculty_name of the page
 */
if (!function_exists('faculty_banner')) {
    function faculty_banner($conn, $page, string $default = 'assets/images/banner/breadcrumb-2.jpg'): array
    {
        $root  = dirname(__DIR__) . '/';
        $out   = [
            'image' => $default,
            'home'  => faculty_label('home'),
            'label' => faculty_label('faculty'),
            'title' => is_array($page) ? faculty_tr($page, 'faculty_name') : '',
        ];
        if (!is_array($page) || empty($page['id'])) return $out;

        $row = null;
        try {
            $st = mysqli_prepare($conn, "SELECT * FROM faculty_page_banners WHERE page_id = ? LIMIT 1");
            if ($st) {
                $pid = (int)$page['id'];
                mysqli_stmt_bind_param($st, "i", $pid);
                mysqli_stmt_execute($st);
                $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st)) ?: null;
            }
        } catch (Throwable $e) { $row = null; }   // table not imported yet

        if ($row) {
            $t = trim(faculty_tr($row, 'crumb_title'));
            $l = trim(faculty_tr($row, 'crumb_label'));
            $h = trim(faculty_tr($row, 'crumb_home'));
            if ($h !== '') $out['home'] = $h;
            if ($t !== '') $out['title'] = $t;
            if ($l !== '') $out['label'] = $l;
            $img = (string)($row['banner_image'] ?? '');
            if ($img !== '' && strpos($img, '..') === false && is_file($root . $img)) {
                $out['image'] = $img;
                return $out;
            }
        }

        $dept = preg_replace('/[^a-z0-9_-]/i', '', preg_replace('/^faculty-/', '', (string)($page['slug'] ?? '')));
        if ($dept !== '') {
            foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                $cand = "assets/images/banner/breadcrumb-{$dept}.{$ext}";
                if (is_file($root . $cand)) { $out['image'] = $cand; break; }
            }
        }
        return $out;
    }
}
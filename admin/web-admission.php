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

$WA_PAGE = 'web-admission.php';
$WA_DEFAULT_IMAGE = 'assets/images/course/admission-bg.jpg';
$WA_UPLOAD_DIR = dirname(__DIR__) . '/uploads/admission-page/';
$WA_UPLOAD_WEB = 'uploads/admission-page/';
$WA_APP_STATUS = ['New', 'Reviewed', 'Accepted', 'Rejected'];

/* Default content (same as admission_page_full.sql). Used by the Reset Default buttons. */
$WA_DEFAULT_SETTINGS = [
    'intro_title' => ['en' => 'First-Year Applicants', 'bn' => 'প্রথম বর্ষের আবেদনকারী', 'fr' => 'Candidats de première année', 'es' => 'Solicitantes de primer año', 'ru' => 'Абитуриенты первого курса'],
    'requirements_title' => ['en' => 'Admission Requirements & Deadlines', 'bn' => 'ভর্তির শর্তাবলি ও সময়সীমা', 'fr' => 'Conditions d\'admission et dates limites', 'es' => 'Requisitos de admisión y plazos', 'ru' => 'Требования к поступлению и сроки'],
    'deadlines_title' => ['en' => 'Application Deadlines', 'bn' => 'আবেদনের সময়সীমা', 'fr' => 'Dates limites de candidature', 'es' => 'Plazos de solicitud', 'ru' => 'Сроки подачи заявлений'],
    'col_event' => ['en' => 'Event', 'bn' => 'বিষয়', 'fr' => 'Étape', 'es' => 'Etapa', 'ru' => 'Этап'],
    'col_early' => ['en' => 'Restrictive Early Action', 'bn' => 'রেস্ট্রিকটিভ আর্লি অ্যাকশন', 'fr' => 'Action anticipée restrictive', 'es' => 'Acción temprana restrictiva', 'ru' => 'Ранний приём (ограничительный)'],
    'col_regular' => ['en' => 'Regular Decision', 'bn' => 'রেগুলার ডিসিশন', 'fr' => 'Décision régulière', 'es' => 'Decisión regular', 'ru' => 'Обычный приём'],
    'note1' => ['en' => 'Nexora reserves the right to evaluate an application and render a final decision even if all pieces of the application have not been received.', 'bn' => 'আবেদনের সব অংশ হাতে না পৌঁছালেও ইউনিপিক্স একটি আবেদন মূল্যায়ন করে চূড়ান্ত সিদ্ধান্ত দেওয়ার অধিকার সংরক্ষণ করে।', 'fr' => 'Nexora se réserve le droit d\'évaluer une candidature et de rendre une décision finale même si tous les éléments du dossier n\'ont pas été reçus.', 'es' => 'Nexora se reserva el derecho de evaluar una solicitud y emitir una decisión final aunque no se hayan recibido todos los documentos de la solicitud.', 'ru' => 'Nexora оставляет за собой право рассмотреть заявление и принять окончательное решение, даже если получены не все документы.'],
    'note2' => ['en' => 'Applicants are limited to a total of three applications for undergraduate admission, whether for first-year admission, transfer admission or a combination of both. If you have submitted fewer than three applications to Nexora, you may reapply.', 'bn' => 'স্নাতক পর্যায়ে ভর্তির জন্য একজন আবেদনকারী সর্বমোট তিনবার আবেদন করতে পারেন—প্রথম বর্ষে ভর্তি, ট্রান্সফার ভর্তি বা দুটো মিলিয়ে। ইউনিপিক্সে তিনবারের কম আবেদন করে থাকলে আপনি আবার আবেদন করতে পারবেন।', 'fr' => 'Chaque candidat peut déposer au maximum trois candidatures en premier cycle, qu\'il s\'agisse d\'une admission en première année, d\'une admission par transfert ou des deux. Si vous avez déposé moins de trois candidatures auprès d\'Nexora, vous pouvez postuler à nouveau.', 'es' => 'Cada solicitante puede presentar un máximo de tres solicitudes de admisión de pregrado, ya sea para primer año, por traslado o una combinación de ambas. Si has presentado menos de tres solicitudes a Nexora, puedes volver a postular.', 'ru' => 'Абитуриент может подать не более трёх заявлений на бакалавриат — на первый курс, о переводе или в сочетании этих вариантов. Если вы подали в Nexora меньше трёх заявлений, вы можете подать заявление повторно.'],
];
$WA_DEFAULT_REQS = [
    ['en' => 'Completed online admission application form', 'bn' => 'সম্পূর্ণ পূরণকৃত অনলাইন ভর্তি আবেদন ফর্ম', 'fr' => 'Formulaire de candidature en ligne dûment rempli', 'es' => 'Formulario de solicitud de admisión en línea completado', 'ru' => 'Заполненная онлайн-форма заявления о поступлении'],
    ['en' => 'Non-refundable application fee (or approved fee waiver, if applicable)', 'bn' => 'অফেরতযোগ্য আবেদন ফি (অথবা প্রযোজ্য ক্ষেত্রে অনুমোদিত ফি মওকুফ)', 'fr' => 'Frais de candidature non remboursables (ou exonération approuvée, le cas échéant)', 'es' => 'Tasa de solicitud no reembolsable (o exención aprobada, si corresponde)', 'ru' => 'Невозвратный сбор за подачу заявления (или утверждённое освобождение от сбора, если применимо)'],
    ['en' => 'Official academic transcripts and certificates from previous institutions', 'bn' => 'পূর্ববর্তী শিক্ষাপ্রতিষ্ঠানের অফিসিয়াল একাডেমিক ট্রান্সক্রিপ্ট ও সনদপত্র', 'fr' => 'Relevés de notes et diplômes officiels des établissements précédents', 'es' => 'Expedientes académicos y certificados oficiales de instituciones anteriores', 'ru' => 'Официальные выписки об успеваемости и документы об образовании из предыдущих учебных заведений'],
    ['en' => 'Valid passport and recent passport-size photographs', 'bn' => 'বৈধ পাসপোর্ট ও সাম্প্রতিক পাসপোর্ট সাইজের ছবি', 'fr' => 'Passeport valide et photos d\'identité récentes', 'es' => 'Pasaporte vigente y fotografías recientes tamaño pasaporte', 'ru' => 'Действующий паспорт и недавние фотографии паспортного формата'],
    ['en' => 'Proof of English language proficiency (IELTS, TOEFL, or equivalent) for international applicants', 'bn' => 'আন্তর্জাতিক আবেদনকারীদের জন্য ইংরেজি দক্ষতার প্রমাণ (IELTS, TOEFL বা সমমান)', 'fr' => 'Justificatif de niveau d\'anglais (IELTS, TOEFL ou équivalent) pour les candidats internationaux', 'es' => 'Acreditación del nivel de inglés (IELTS, TOEFL o equivalente) para solicitantes internacionales', 'ru' => 'Подтверждение знания английского языка (IELTS, TOEFL или эквивалент) для иностранных абитуриентов'],
    ['en' => 'Letters of recommendation (if required by the program)', 'bn' => 'সুপারিশপত্র (প্রোগ্রামে প্রয়োজন হলে)', 'fr' => 'Lettres de recommandation (si le programme l\'exige)', 'es' => 'Cartas de recomendación (si el programa lo exige)', 'ru' => 'Рекомендательные письма (если требуются программой)'],
    ['en' => 'Statement of purpose or personal statement (for selected programs)', 'bn' => 'স্টেটমেন্ট অব পারপাস বা ব্যক্তিগত বিবৃতি (নির্দিষ্ট প্রোগ্রামের জন্য)', 'fr' => 'Lettre de motivation ou déclaration personnelle (pour certains programmes)', 'es' => 'Carta de motivación o declaración personal (para determinados programas)', 'ru' => 'Мотивационное письмо или личное заявление (для отдельных программ)'],
    ['en' => 'Admission test and/or interview (online or in-person, if applicable)', 'bn' => 'ভর্তি পরীক্ষা এবং/অথবা সাক্ষাৎকার (অনলাইন বা সরাসরি, প্রযোজ্য ক্ষেত্রে)', 'fr' => 'Test d\'admission et/ou entretien (en ligne ou en présentiel, le cas échéant)', 'es' => 'Examen de admisión y/o entrevista (en línea o presencial, si corresponde)', 'ru' => 'Вступительный тест и/или собеседование (онлайн или очно, если применимо)'],
    ['en' => 'Medical fitness certificate may be required at the time of final enrollment', 'bn' => 'চূড়ান্ত ভর্তির সময় মেডিকেল ফিটনেস সনদ প্রয়োজন হতে পারে', 'fr' => 'Un certificat d\'aptitude médicale peut être exigé lors de l\'inscription définitive', 'es' => 'Puede requerirse un certificado médico de aptitud en el momento de la matrícula definitiva', 'ru' => 'При окончательном зачислении может потребоваться медицинская справка'],
    ['en' => 'All required documents must be submitted within the announced intake deadlines', 'bn' => 'প্রয়োজনীয় সব কাগজপত্র ঘোষিত ইনটেকের সময়সীমার মধ্যে জমা দিতে হবে', 'fr' => 'Tous les documents requis doivent être remis avant les dates limites annoncées', 'es' => 'Todos los documentos requeridos deben presentarse dentro de los plazos anunciados', 'ru' => 'Все необходимые документы должны быть поданы в объявленные сроки набора'],
];
$WA_DEFAULT_DEADLINES = [
    ['event' => ['en' => 'Standard Application Deadline', 'bn' => 'আবেদনের সাধারণ শেষ তারিখ', 'fr' => 'Date limite de candidature', 'es' => 'Fecha límite de solicitud', 'ru' => 'Крайний срок подачи заявления'],
     'early' => ['en' => 'November 1', 'bn' => '১ নভেম্বর', 'fr' => '1er novembre', 'es' => '1 de noviembre', 'ru' => '1 ноября'],
     'regular' => ['en' => 'January 10', 'bn' => '১০ জানুয়ারি', 'fr' => '10 janvier', 'es' => '10 de enero', 'ru' => '10 января']],
    ['event' => ['en' => 'Notification of Missing Documents', 'bn' => 'অসম্পূর্ণ কাগজপত্রের নোটিফিকেশন', 'fr' => 'Notification des documents manquants', 'es' => 'Notificación de documentos faltantes', 'ru' => 'Уведомление о недостающих документах'],
     'early' => ['en' => 'Mid-November', 'bn' => 'নভেম্বরের মাঝামাঝি', 'fr' => 'Mi-novembre', 'es' => 'Mediados de noviembre', 'ru' => 'Середина ноября'],
     'regular' => ['en' => 'Mid-February', 'bn' => 'ফেব্রুয়ারির মাঝামাঝি', 'fr' => 'Mi-février', 'es' => 'Mediados de febrero', 'ru' => 'Середина февраля']],
    ['event' => ['en' => 'Decision Released By', 'bn' => 'সিদ্ধান্ত প্রকাশের সময়', 'fr' => 'Publication de la décision', 'es' => 'Publicación de la decisión', 'ru' => 'Объявление решения'],
     'early' => ['en' => 'Mid-December', 'bn' => 'ডিসেম্বরের মাঝামাঝি', 'fr' => 'Mi-décembre', 'es' => 'Mediados de diciembre', 'ru' => 'Середина декабря'],
     'regular' => ['en' => 'Early April', 'bn' => 'এপ্রিলের শুরুতে', 'fr' => 'Début avril', 'es' => 'Principios de abril', 'ru' => 'Начало апреля']],
    ['event' => ['en' => 'Student Reply Date', 'bn' => 'শিক্ষার্থীর উত্তর দেওয়ার শেষ তারিখ', 'fr' => 'Date limite de réponse de l\'étudiant', 'es' => 'Fecha límite de respuesta del estudiante', 'ru' => 'Срок ответа абитуриента'],
     'early' => ['en' => 'May 1', 'bn' => '১ মে', 'fr' => '1er mai', 'es' => '1 de mayo', 'ru' => '1 мая'],
     'regular' => ['en' => 'May 1', 'bn' => '১ মে', 'fr' => '1er mai', 'es' => '1 de mayo', 'ru' => '1 мая']],
];
/* Form texts: key => [admin label, group, multi-line?, defaults] */
$WA_LABELS = [
    'form_title' => ['label' => 'Form title', 'group' => 'Section titles', 'multi' => false, 'default' => ['en' => 'Application Details', 'bn' => 'আবেদনের বিবরণ', 'fr' => 'Détails de la candidature', 'es' => 'Detalles de la solicitud', 'ru' => 'Данные заявления']],
    'personal_information' => ['label' => 'Personal Information title', 'group' => 'Section titles', 'multi' => false, 'default' => ['en' => 'Personal Information', 'bn' => 'ব্যক্তিগত তথ্য', 'fr' => 'Informations personnelles', 'es' => 'Información personal', 'ru' => 'Личная информация']],
    'academic_information' => ['label' => 'Academic Information title', 'group' => 'Section titles', 'multi' => false, 'default' => ['en' => 'Academic Information', 'bn' => 'একাডেমিক তথ্য', 'fr' => 'Parcours scolaire', 'es' => 'Información académica', 'ru' => 'Сведения об образовании']],
    'financial_information' => ['label' => 'Financial Information title', 'group' => 'Section titles', 'multi' => false, 'default' => ['en' => 'Financial Information', 'bn' => 'আর্থিক তথ্য', 'fr' => 'Informations financières', 'es' => 'Información financiera', 'ru' => 'Финансовая информация']],
    'agreement_submission' => ['label' => 'Agreement title', 'group' => 'Section titles', 'multi' => false, 'default' => ['en' => 'Agreement and Submission', 'bn' => 'সম্মতি ও জমাদান', 'fr' => 'Engagement et envoi', 'es' => 'Aceptación y envío', 'ru' => 'Согласие и отправка']],
    'first_name' => ['label' => 'First name — label', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'First Name', 'bn' => 'নামের প্রথম অংশ', 'fr' => 'Prénom', 'es' => 'Nombre', 'ru' => 'Имя']],
    'ph_first_name' => ['label' => 'First name — placeholder', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'First name', 'bn' => 'নামের প্রথম অংশ লিখুন', 'fr' => 'Votre prénom', 'es' => 'Tu nombre', 'ru' => 'Ваше имя']],
    'last_name' => ['label' => 'Last name — label', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Last Name', 'bn' => 'নামের শেষ অংশ', 'fr' => 'Nom', 'es' => 'Apellido', 'ru' => 'Фамилия']],
    'ph_last_name' => ['label' => 'Last name — placeholder', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Last name', 'bn' => 'নামের শেষ অংশ লিখুন', 'fr' => 'Votre nom', 'es' => 'Tu apellido', 'ru' => 'Ваша фамилия']],
    'email' => ['label' => 'Email — label', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Email', 'bn' => 'ইমেইল', 'fr' => 'E-mail', 'es' => 'Correo electrónico', 'ru' => 'Эл. почта']],
    'ph_email' => ['label' => 'Email — placeholder', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Enter your mail', 'bn' => 'আপনার ইমেইল লিখুন', 'fr' => 'Votre adresse e-mail', 'es' => 'Tu correo electrónico', 'ru' => 'Ваш адрес эл. почты']],
    'phone' => ['label' => 'Phone — label', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Phone Number', 'bn' => 'ফোন নম্বর', 'fr' => 'Numéro de téléphone', 'es' => 'Número de teléfono', 'ru' => 'Номер телефона']],
    'ph_phone' => ['label' => 'Phone — placeholder', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Enter Phone Number', 'bn' => 'ফোন নম্বর লিখুন', 'fr' => 'Votre numéro de téléphone', 'es' => 'Tu número de teléfono', 'ru' => 'Ваш номер телефона']],
    'dob' => ['label' => 'Date of birth — label', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Date Of Birth', 'bn' => 'জন্ম তারিখ', 'fr' => 'Date de naissance', 'es' => 'Fecha de nacimiento', 'ru' => 'Дата рождения']],
    'ph_dob' => ['label' => 'Date of birth — placeholder', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'dd/mm/yy', 'bn' => 'দিন/মাস/বছর', 'fr' => 'jj/mm/aa', 'es' => 'dd/mm/aa', 'ru' => 'дд/мм/гг']],
    'gender' => ['label' => 'Gender — label', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Gender', 'bn' => 'লিঙ্গ', 'fr' => 'Genre', 'es' => 'Género', 'ru' => 'Пол']],
    'opt_gender' => ['label' => 'Gender — first (empty) option', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Gender', 'bn' => 'লিঙ্গ নির্বাচন করুন', 'fr' => 'Sélectionnez', 'es' => 'Selecciona', 'ru' => 'Выберите']],
    'opt_male' => ['label' => 'Gender — Male', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Male', 'bn' => 'পুরুষ', 'fr' => 'Homme', 'es' => 'Masculino', 'ru' => 'Мужской']],
    'opt_female' => ['label' => 'Gender — Female', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Female', 'bn' => 'নারী', 'fr' => 'Femme', 'es' => 'Femenino', 'ru' => 'Женский']],
    'country' => ['label' => 'Country — label', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Select Your Country', 'bn' => 'আপনার দেশ', 'fr' => 'Votre pays', 'es' => 'Tu país', 'ru' => 'Ваша страна']],
    'ph_country' => ['label' => 'Country — placeholder', 'group' => 'Personal information', 'multi' => false, 'default' => ['en' => 'Country', 'bn' => 'দেশের নাম', 'fr' => 'Pays', 'es' => 'País', 'ru' => 'Страна']],
    'college' => ['label' => 'College name — label', 'group' => 'Academic information', 'multi' => false, 'default' => ['en' => 'College Name', 'bn' => 'কলেজের নাম', 'fr' => 'Nom de l\'établissement', 'es' => 'Nombre del colegio', 'ru' => 'Учебное заведение']],
    'ph_college' => ['label' => 'College name — placeholder', 'group' => 'Academic information', 'multi' => false, 'default' => ['en' => 'College Name', 'bn' => 'কলেজের নাম লিখুন', 'fr' => 'Nom de votre établissement', 'es' => 'Nombre de tu colegio', 'ru' => 'Название учебного заведения']],
    'gpa' => ['label' => 'GPA — label', 'group' => 'Academic information', 'multi' => false, 'default' => ['en' => 'Enter Your GPA', 'bn' => 'আপনার জিপিএ', 'fr' => 'Votre moyenne (GPA)', 'es' => 'Tu promedio (GPA)', 'ru' => 'Ваш средний балл (GPA)']],
    'ph_gpa' => ['label' => 'GPA — placeholder', 'group' => 'Academic information', 'multi' => false, 'default' => ['en' => 'Enter your GPA', 'bn' => 'জিপিএ লিখুন', 'fr' => 'Votre moyenne', 'es' => 'Tu promedio', 'ru' => 'Средний балл']],
    'current_college' => ['label' => 'Current college — label', 'group' => 'Academic information', 'multi' => false, 'default' => ['en' => 'Current College', 'bn' => 'বর্তমান কলেজ', 'fr' => 'Établissement actuel', 'es' => 'Colegio actual', 'ru' => 'Текущее учебное заведение']],
    'ph_current_college' => ['label' => 'Current college — placeholder', 'group' => 'Academic information', 'multi' => false, 'default' => ['en' => 'Current college', 'bn' => 'বর্তমান কলেজের নাম', 'fr' => 'Votre établissement actuel', 'es' => 'Tu colegio actual', 'ru' => 'Текущее учебное заведение']],
    'current_gpa' => ['label' => 'Current GPA — label', 'group' => 'Academic information', 'multi' => false, 'default' => ['en' => 'Current GPA', 'bn' => 'বর্তমান জিপিএ', 'fr' => 'Moyenne actuelle', 'es' => 'Promedio actual', 'ru' => 'Текущий средний балл']],
    'ph_current_gpa' => ['label' => 'Current GPA — placeholder', 'group' => 'Academic information', 'multi' => false, 'default' => ['en' => 'Current GPA', 'bn' => 'বর্তমান জিপিএ লিখুন', 'fr' => 'Votre moyenne actuelle', 'es' => 'Tu promedio actual', 'ru' => 'Текущий средний балл']],
    'income' => ['label' => 'Household income — label', 'group' => 'Financial information', 'multi' => false, 'default' => ['en' => 'Household Income', 'bn' => 'পারিবারিক আয়', 'fr' => 'Revenu du foyer', 'es' => 'Ingresos del hogar', 'ru' => 'Доход семьи']],
    'income_options' => ['label' => 'Household income — options (one per line)', 'group' => 'Financial information', 'multi' => true, 'default' => ['en' => 'Less than $1k
Less than $2k
Less than $3k', 'bn' => '১ হাজার ডলারের কম
২ হাজার ডলারের কম
৩ হাজার ডলারের কম', 'fr' => 'Moins de 1 000 $
Moins de 2 000 $
Moins de 3 000 $', 'es' => 'Menos de 1.000 $
Menos de 2.000 $
Menos de 3.000 $', 'ru' => 'Менее 1 000 $
Менее 2 000 $
Менее 3 000 $']],
    'need_aid' => ['label' => 'Need-based aid — label', 'group' => 'Financial information', 'multi' => false, 'default' => ['en' => 'Applying For Need-Based Financial Aid', 'bn' => 'প্রয়োজনভিত্তিক আর্থিক সহায়তার জন্য আবেদন', 'fr' => 'Demande d\'aide financière selon les besoins', 'es' => 'Solicitud de ayuda financiera según necesidad', 'ru' => 'Заявка на финансовую помощь по нуждаемости']],
    'opt_yes' => ['label' => 'Need-based aid — Yes', 'group' => 'Financial information', 'multi' => false, 'default' => ['en' => 'Yes', 'bn' => 'হ্যাঁ', 'fr' => 'Oui', 'es' => 'Sí', 'ru' => 'Да']],
    'opt_no' => ['label' => 'Need-based aid — No', 'group' => 'Financial information', 'multi' => false, 'default' => ['en' => 'No', 'bn' => 'না', 'fr' => 'Non', 'es' => 'No', 'ru' => 'Нет']],
    'agreement_text' => ['label' => 'Agreement paragraph', 'group' => 'Agreement & submit', 'multi' => true, 'default' => ['en' => 'By submitting this application, I confirm that all information provided is accurate and complete. I understand that any false information may result in the disqualification of my application.', 'bn' => 'এই আবেদন জমা দিয়ে আমি নিশ্চিত করছি যে প্রদত্ত সব তথ্য সঠিক ও সম্পূর্ণ। আমি জানি, কোনো ভুল তথ্য দিলে আমার আবেদন বাতিল হতে পারে।', 'fr' => 'En soumettant cette candidature, je confirme que toutes les informations fournies sont exactes et complètes. Je comprends que toute fausse information peut entraîner le rejet de ma candidature.', 'es' => 'Al enviar esta solicitud, confirmo que toda la información proporcionada es exacta y completa. Entiendo que cualquier información falsa puede provocar la descalificación de mi solicitud.', 'ru' => 'Отправляя это заявление, я подтверждаю, что вся предоставленная информация точна и полна. Я понимаю, что недостоверные сведения могут привести к отклонению моего заявления.']],
    'attachment' => ['label' => 'File upload — label', 'group' => 'Agreement & submit', 'multi' => false, 'default' => ['en' => 'Application Submission', 'bn' => 'আবেদনের কাগজপত্র (ফাইল)', 'fr' => 'Pièce jointe', 'es' => 'Documento adjunto', 'ru' => 'Прикреплённый документ']],
    'privacy_notice' => ['label' => 'Privacy checkbox text', 'group' => 'Agreement & submit', 'multi' => false, 'default' => ['en' => 'By submitting this form, you agree to the Nexora University Privacy Notice', 'bn' => 'এই ফর্ম জমা দিয়ে আপনি ইউনিপিক্স ইউনিভার্সিটির গোপনীয়তা নীতিতে সম্মতি দিচ্ছেন', 'fr' => 'En envoyant ce formulaire, vous acceptez la politique de confidentialité de l\'Université Nexora', 'es' => 'Al enviar este formulario, aceptas el Aviso de Privacidad de la Universidad Nexora', 'ru' => 'Отправляя эту форму, вы соглашаетесь с Политикой конфиденциальности Университета Nexora']],
    'btn_submit' => ['label' => 'Submit button', 'group' => 'Agreement & submit', 'multi' => false, 'default' => ['en' => 'Submit Application', 'bn' => 'আবেদন জমা দিন', 'fr' => 'Envoyer la candidature', 'es' => 'Enviar solicitud', 'ru' => 'Отправить заявление']],
    'msg_success' => ['label' => 'Message — application sent', 'group' => 'Messages', 'multi' => true, 'default' => ['en' => 'Thank you! Your application has been submitted successfully. Our admissions team will contact you soon.', 'bn' => 'ধন্যবাদ! আপনার আবেদন সফলভাবে জমা হয়েছে। আমাদের ভর্তি টিম শীঘ্রই আপনার সাথে যোগাযোগ করবে।', 'fr' => 'Merci ! Votre candidature a bien été envoyée. Notre service des admissions vous contactera prochainement.', 'es' => '¡Gracias! Tu solicitud se ha enviado correctamente. Nuestro equipo de admisiones se pondrá en contacto contigo pronto.', 'ru' => 'Спасибо! Ваше заявление успешно отправлено. Приёмная комиссия скоро свяжется с вами.']],
    'err_required' => ['label' => 'Error — required fields', 'group' => 'Messages', 'multi' => true, 'default' => ['en' => 'Please fill in all required fields: first name, last name, email, phone number and country.', 'bn' => 'অনুগ্রহ করে প্রয়োজনীয় সব ঘর পূরণ করুন: নামের প্রথম অংশ, শেষ অংশ, ইমেইল, ফোন নম্বর ও দেশ।', 'fr' => 'Veuillez remplir tous les champs obligatoires : prénom, nom, e-mail, téléphone et pays.', 'es' => 'Completa todos los campos obligatorios: nombre, apellido, correo electrónico, teléfono y país.', 'ru' => 'Заполните все обязательные поля: имя, фамилия, эл. почта, телефон и страна.']],
    'err_email' => ['label' => 'Error — wrong email', 'group' => 'Messages', 'multi' => true, 'default' => ['en' => 'Please enter a valid email address.', 'bn' => 'অনুগ্রহ করে একটি সঠিক ইমেইল ঠিকানা দিন।', 'fr' => 'Veuillez saisir une adresse e-mail valide.', 'es' => 'Introduce un correo electrónico válido.', 'ru' => 'Введите корректный адрес эл. почты.']],
    'err_agree' => ['label' => 'Error — privacy not accepted', 'group' => 'Messages', 'multi' => true, 'default' => ['en' => 'Please accept the privacy notice to submit your application.', 'bn' => 'আবেদন জমা দিতে গোপনীয়তা নীতিতে সম্মতি দিন।', 'fr' => 'Veuillez accepter la politique de confidentialité pour envoyer votre candidature.', 'es' => 'Acepta el aviso de privacidad para enviar tu solicitud.', 'ru' => 'Чтобы отправить заявление, примите политику конфиденциальности.']],
    'err_file' => ['label' => 'Error — wrong file', 'group' => 'Messages', 'multi' => true, 'default' => ['en' => 'The file must be a PDF, Word document or image (JPG, PNG) of 5 MB or less.', 'bn' => 'ফাইলটি অবশ্যই PDF, Word বা ছবি (JPG, PNG) হতে হবে এবং আকার ৫ MB-এর বেশি হতে পারবে না।', 'fr' => 'Le fichier doit être un PDF, un document Word ou une image (JPG, PNG) de 5 Mo maximum.', 'es' => 'El archivo debe ser un PDF, un documento de Word o una imagen (JPG, PNG) de 5 MB como máximo.', 'ru' => 'Файл должен быть в формате PDF, Word или изображением (JPG, PNG) размером не более 5 МБ.']],
    'err_too_long' => ['label' => 'Error — text too long', 'group' => 'Messages', 'multi' => true, 'default' => ['en' => 'One of the fields is too long. Please shorten it and try again.', 'bn' => 'একটি ঘরের লেখা অনেক বড় হয়েছে। অনুগ্রহ করে ছোট করে আবার চেষ্টা করুন।', 'fr' => 'L\'un des champs est trop long. Veuillez le raccourcir et réessayer.', 'es' => 'Uno de los campos es demasiado largo. Acórtalo e inténtalo de nuevo.', 'ru' => 'Одно из полей слишком длинное. Сократите его и попробуйте снова.']],
    'err_failed' => ['label' => 'Error — could not save', 'group' => 'Messages', 'multi' => true, 'default' => ['en' => 'Sorry, your application could not be saved. Please try again later.', 'bn' => 'দুঃখিত, আপনার আবেদন সংরক্ষণ করা যায়নি। অনুগ্রহ করে পরে আবার চেষ্টা করুন।', 'fr' => 'Désolé, votre candidature n\'a pas pu être enregistrée. Veuillez réessayer plus tard.', 'es' => 'Lo sentimos, no se pudo guardar tu solicitud. Inténtalo de nuevo más tarde.', 'ru' => 'Извините, не удалось сохранить заявление. Повторите попытку позже.']],
];

/* ---------- Helpers ---------- */
function wa_langs()
{
    return ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
}

function wa_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function wa_attr_json($data)
{
    return wa_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function wa_date($v)
{
    return !empty($v) ? date('Y-m-d', strtotime($v)) : '—';
}

function wa_lower($v)
{
    $v = trim((string)$v);
    return function_exists('mb_strtolower') ? mb_strtolower($v, 'UTF-8') : strtolower($v);
}

function wa_cut($v, $width)
{
    $v = (string)$v;
    return function_exists('mb_strimwidth') ? mb_strimwidth($v, 0, $width, '…', 'UTF-8') : substr($v, 0, $width);
}

/* Flash message shown inside one section after the redirect. */
function wa_flash($type, $text, $section)
{
    $_SESSION['wa_flash'] = ['type' => $type, 'text' => $text, 'section' => $section];
}

function wa_flash_html($flash, $section)
{
    if (!$flash || $flash['section'] !== $section) return '';
    $ok = $flash['type'] === 'success';
    return '<div class="wa-alert ' . ($ok ? 'ok' : 'err') . '" role="alert"><i class="fa-solid '
        . ($ok ? 'fa-circle-check' : 'fa-triangle-exclamation') . '"></i> ' . wa_e($flash['text'])
        . '<button type="button" class="wa-alert-x" onclick="this.parentNode.remove()" aria-label="Close">&times;</button></div>';
}

function wa_back($anchor = '')
{
    global $WA_PAGE;
    header('Location: ' . $WA_PAGE . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function wa_status($v)
{
    return ($v === 'Inactive') ? 'Inactive' : 'Active';
}

function wa_csrf()
{
    if (empty($_SESSION['wa_csrf'])) $_SESSION['wa_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['wa_csrf'];
}

function wa_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . wa_e(wa_csrf()) . '">';
}

/* Read "<prefix>_en", "<prefix>_bn", ... from the POST body. */
function wa_post_langs($prefix, $max = 0)
{
    $out = [];
    foreach (array_keys(wa_langs()) as $l) {
        $v = trim((string)($_POST[$prefix . '_' . $l] ?? ''));
        $out[$l] = $max > 0 ? mb_substr($v, 0, $max) : $v;
    }
    return $out;
}

/* Pick "<base>_en", "<base>_bn", ... out of a DB row. */
function wa_row_langs(array $row, $base)
{
    $out = [];
    foreach (array_keys(wa_langs()) as $l) $out[$l] = (string)($row[$base . '_' . $l] ?? '');
    return $out;
}

/* ['en' => 'x', ...] + 'title'  ->  ['title_en' => 'x', ...] */
function wa_lang_cols($base, array $values)
{
    $out = [];
    foreach (array_keys(wa_langs()) as $l) $out[$base . '_' . $l] = (string)($values[$l] ?? '');
    return $out;
}

/* Text in one language, falling back to English. */
function wa_t(array $row, $base, $lang)
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
}

/* BN / FR / ES / RU badges: green = translated, grey = missing (website shows English). */
function wa_chips(array $row, array $bases)
{
    $html = '<div class="bd-langs">';
    foreach (wa_langs() as $l => $name) {
        if ($l === 'en') continue;
        $done = true;
        foreach ($bases as $b) {
            if (trim((string)($row[$b . '_' . $l] ?? '')) === '') $done = false;
        }
        $html .= '<span class="bd-lang' . ($done ? '' : ' miss') . '" title="' . wa_e($name) . ': '
            . ($done ? 'translated' : 'missing, English is shown') . '">' . strtoupper($l) . '</span>';
    }
    return $html . '</div>';
}

/* Language switch buttons (inside a .wa-lang-scope block). */
function wa_lang_tabs($small = false)
{
    $html = '<div class="bd-tabs' . ($small ? ' bd-tabs-sm' : '') . '" role="tablist" aria-label="Languages">';
    foreach (wa_langs() as $code => $name) {
        $html .= '<button type="button" role="tab" class="bd-tab wa-lang-tab' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '" aria-selected="' . ($code === 'en' ? 'true' : 'false') . '">'
            . '<span class="bd-tab-code">' . strtoupper($code) . '</span> ' . wa_e($name) . ($code === 'en' ? ' <span class="bd-req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

/* One input per language; only the active language is visible. */
function wa_lang_input($name, array $values, $class = '', $maxlength = 255, $placeholder = '', $required = true)
{
    $html = '';
    foreach (wa_langs() as $code => $label) {
        $html .= '<input type="text" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . wa_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '" value="' . wa_e($values[$code] ?? '') . '"'
            . ' placeholder="' . wa_e($code === 'en' ? $placeholder : $label . ' (empty = English)') . '"'
            . ($code === 'en' && $required ? ' required' : '') . '>';
    }
    return $html;
}

function wa_lang_textarea($name, array $values, $class = '', $rows = 3, $placeholder = '', $required = true)
{
    $html = '';
    foreach (wa_langs() as $code => $label) {
        $html .= '<textarea data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . wa_e($name . '_' . $code) . '" rows="' . (int)$rows . '"'
            . ' placeholder="' . wa_e($code === 'en' ? $placeholder : $label . ' (empty = English)') . '"'
            . ($code === 'en' && $required ? ' required' : '') . '>' . wa_e($values[$code] ?? '') . '</textarea>';
    }
    return $html;
}

/* ---------- Database helpers (PHP 8.1+ throws on SQL errors: always caught here) ---------- */
function wa_exec($conn, $sql, $types = '', array $params = [])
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

function wa_rows($conn, $sql, $types = '', array $params = [])
{
    $rows = [];
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) return [];
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
        }
        mysqli_stmt_close($stmt);
    } catch (Throwable $e) {
        return [];
    }
    return $rows;
}

function wa_insert($conn, $table, array $data, array $intCols = [])
{
    $cols = array_keys($data);
    $types = '';
    foreach ($cols as $c) $types .= in_array($c, $intCols, true) ? 'i' : 's';
    return wa_exec($conn, "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES ("
        . implode(', ', array_fill(0, count($cols), '?')) . ")", $types, array_values($data));
}

function wa_update($conn, $table, array $data, $id, array $intCols = [])
{
    $sets = [];
    $types = '';
    foreach (array_keys($data) as $c) {
        $sets[] = "`$c` = ?";
        $types .= in_array($c, $intCols, true) ? 'i' : 's';
    }
    $sets[] = "`updated_at` = NOW()";
    return wa_exec($conn, "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE id = ?", $types . 'i',
        array_merge(array_values($data), [(int)$id]));
}

/* Update columns of the settings row (only names built in this file are passed in). */
function wa_update_settings($conn, array $fields, $touch = '')
{
    $sets = [];
    foreach (array_keys($fields) as $c) $sets[] = "`$c` = ?";
    if ($touch !== '') $sets[] = "`$touch` = NOW()";
    return wa_exec($conn, "UPDATE admission_page_settings SET " . implode(', ', $sets) . " WHERE id = 1",
        str_repeat('s', count($fields)), array_map('strval', array_values($fields)));
}

/* Image paths are stored relative to the website root; the admin lives one folder deeper. */
function wa_img_src($path)
{
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^(https?:)?//~i', $path)) return $path;
    return '../' . ltrim($path, '/');
}

/* Remove a file only if it was uploaded through this page / the website form. */
function wa_delete_file($path, $prefix)
{
    $path = (string)$path;
    if ($path !== '' && strpos($path, $prefix) === 0 && strpos($path, '..') === false) {
        $disk = dirname(__DIR__) . '/' . $path;
        if (is_file($disk)) @unlink($disk);
    }
}

/* Save an uploaded JPG/PNG/WEBP (max 5 MB). Returns the stored path, '' if no file, or sets $error. */
function wa_upload_image($field, $dir, $web, &$error)
{
    $error = '';
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return '';
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $error = 'Image upload failed. Please choose the image again.';
        return '';
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        $error = 'Image must be 5 MB or smaller.';
        return '';
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) {
        $error = 'Only JPG, PNG and WEBP images are allowed.';
        return '';
    }
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_dir($dir) || !is_writable($dir)) {
        $error = 'Upload folder is not writable: ' . $web;
        return '';
    }
    $name = 'admission-intro-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        $error = 'Could not save the uploaded image.';
        return '';
    }
    return $web . $name;
}

function wa_insert_requirements($conn, array $items)
{
    $order = 1;
    foreach ($items as $item) {
        if (!wa_insert($conn, 'admission_requirements', wa_lang_cols('text', $item) + ['sort_order' => $order++, 'status' => 'Active'], ['sort_order'])) return false;
    }
    return true;
}

function wa_insert_deadlines($conn, array $rows)
{
    $order = 1;
    foreach ($rows as $r) {
        $data = wa_lang_cols('event', $r['event']) + wa_lang_cols('early', $r['early']) + wa_lang_cols('regular', $r['regular'])
            + ['sort_order' => $order++, 'status' => 'Active'];
        if (!wa_insert($conn, 'admission_deadlines', $data, ['sort_order'])) return false;
    }
    return true;
}

/* ---------- Tables present? ---------- */
$waDbError = '';
foreach (['admission_page_settings', 'admission_requirements', 'admission_deadlines', 'admission_page_labels', 'admission_applications'] as $waTable) {
    try {
        if (!mysqli_query($conn, "SELECT 1 FROM `$waTable` LIMIT 1")) throw new Exception('missing');
    } catch (Throwable $e) {
        $waDbError = "Table `$waTable` was not found. Import admission_page_full.sql in phpMyAdmin.";
        break;
    }
}

/* ---------- Downloads (GET): applicant file + CSV export ---------- */
if ($waDbError === '' && isset($_GET['download'])) {
    $app = wa_rows($conn, "SELECT attachment, attachment_name FROM admission_applications WHERE id = ?", 'i', [(int)$_GET['download']]);
    $path = $app ? (string)$app[0]['attachment'] : '';
    $disk = dirname(__DIR__) . '/' . $path;
    if ($path === '' || strpos($path, 'uploads/admission-applications/') !== 0 || strpos($path, '..') !== false || !is_file($disk)) {
        http_response_code(404);
        exit('File not found.');
    }
    $name = trim((string)$app[0]['attachment_name']) !== '' ? $app[0]['attachment_name'] : basename($path);
    $name = preg_replace('/[^\w.\- ()]+/u', '_', $name);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($disk) ?: 'application/octet-stream';
    $inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($disk));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($disk);
    exit();
}

if ($waDbError === '' && ($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="admission-applications-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows Bangla / Russian correctly
    $cols = ['id', 'first_name', 'last_name', 'email', 'phone', 'dob', 'gender', 'country', 'college', 'gpa',
             'current_college', 'current_gpa', 'income', 'need_aid', 'attachment_name', 'lang', 'status', 'note', 'created_at', 'updated_at'];
    fputcsv($out, $cols);
    foreach (wa_rows($conn, "SELECT * FROM admission_applications ORDER BY created_at DESC, id DESC") as $r) {
        $line = [];
        foreach ($cols as $c) {
            $v = (string)($r[$c] ?? '');
            if ($v !== '' && strpos('=+-@', $v[0]) !== false) $v = "'" . $v;   // no spreadsheet formulas
            $line[] = $v;
        }
        fputcsv($out, $line);
    }
    fclose($out);
    exit();
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $section = [
        'intro_save' => 'sec-intro', 'intro_reset' => 'sec-intro',
        'req_title_save' => 'sec-req', 'req_save' => 'sec-req', 'req_toggle' => 'sec-req', 'req_delete' => 'sec-req', 'req_reset' => 'sec-req',
        'dl_head_save' => 'sec-deadlines', 'dl_save' => 'sec-deadlines', 'dl_toggle' => 'sec-deadlines', 'dl_delete' => 'sec-deadlines', 'dl_reset' => 'sec-deadlines',
        'notes_save' => 'sec-notes', 'notes_reset' => 'sec-notes',
        'labels_save' => 'sec-labels', 'labels_reset' => 'sec-labels',
        'app_save' => 'sec-apps', 'app_delete' => 'sec-apps',
    ][$action] ?? 'sec-intro';

    if ($waDbError !== '') {
        wa_flash('danger', $waDbError, $section);
        wa_back($section);
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(wa_csrf(), $_POST['csrf'])) {
        wa_flash('danger', 'Your session expired. Please try again.', $section);
        wa_back($section);
    }

    switch ($action) {
        /* ----- First-Year Applicants ----- */
        case 'intro_save':
            $title = wa_post_langs('intro_title', 255);
            if ($title['en'] === '') {
                wa_flash('danger', 'English section title is required.', $section);
                wa_back($section);
            }
            $old = wa_rows($conn, "SELECT intro_image FROM admission_page_settings WHERE id = 1");
            $oldImage = $old ? (string)$old[0]['intro_image'] : '';
            $fields = wa_lang_cols('intro_title', $title);
            $newImage = wa_upload_image('intro_image_file', $WA_UPLOAD_DIR, $WA_UPLOAD_WEB, $upErr);
            if ($upErr !== '') {
                wa_flash('danger', $upErr, $section);
                wa_back($section);
            }
            if ($newImage !== '') {
                $fields['intro_image'] = $newImage;
            } elseif (!empty($_POST['intro_use_default'])) {
                $fields['intro_image'] = $WA_DEFAULT_IMAGE;
            }
            $ok = wa_update_settings($conn, $fields, 'intro_updated_at');
            if ($ok && isset($fields['intro_image']) && $fields['intro_image'] !== $oldImage) wa_delete_file($oldImage, $WA_UPLOAD_WEB);
            if (!$ok && $newImage !== '') wa_delete_file($newImage, $WA_UPLOAD_WEB);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'First-Year Applicants section saved.' : 'Could not save the section.', $section);
            wa_back($section);

        case 'intro_reset':
            $old = wa_rows($conn, "SELECT intro_image FROM admission_page_settings WHERE id = 1");
            $ok = wa_update_settings($conn, wa_lang_cols('intro_title', $WA_DEFAULT_SETTINGS['intro_title']) + ['intro_image' => $WA_DEFAULT_IMAGE], 'intro_updated_at');
            if ($ok && $old) wa_delete_file($old[0]['intro_image'], $WA_UPLOAD_WEB);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Default title and image restored.' : 'Could not restore the defaults.', $section);
            wa_back($section);

        /* ----- Requirements ----- */
        case 'req_title_save':
            $title = wa_post_langs('requirements_title', 255);
            if ($title['en'] === '') {
                wa_flash('danger', 'English section title is required.', $section);
                wa_back($section);
            }
            $ok = wa_update_settings($conn, wa_lang_cols('requirements_title', $title), 'requirements_updated_at');
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Section title saved.' : 'Could not save the title.', $section);
            wa_back($section);

        case 'req_save':
            $text = wa_post_langs('text');
            if ($text['en'] === '') {
                wa_flash('danger', 'English requirement text is required.', $section);
                wa_back($section);
            }
            $data = wa_lang_cols('text', $text) + ['sort_order' => max(1, (int)($_POST['sort_order'] ?? 1)), 'status' => wa_status($_POST['status'] ?? 'Active')];
            $ok = $id > 0 ? wa_update($conn, 'admission_requirements', $data, $id, ['sort_order'])
                          : wa_insert($conn, 'admission_requirements', $data, ['sort_order']);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Requirement saved.' : 'Could not save the requirement.', $section);
            wa_back($section);

        case 'req_toggle':
            $ok = wa_exec($conn, "UPDATE admission_requirements SET status = IF(status = 'Active', 'Inactive', 'Active'), updated_at = NOW() WHERE id = ?", 'i', [$id]);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Status updated.' : 'Could not update the status.', $section);
            wa_back($section);

        case 'req_delete':
            $ok = wa_exec($conn, "DELETE FROM admission_requirements WHERE id = ?", 'i', [$id]);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Requirement deleted.' : 'Could not delete the requirement.', $section);
            wa_back($section);

        case 'req_reset':
            $ok = wa_exec($conn, "DELETE FROM admission_requirements") && wa_insert_requirements($conn, $WA_DEFAULT_REQS);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Default 10 requirements restored (5 languages).' : 'Could not restore the defaults.', $section);
            wa_back($section);

        /* ----- Deadlines ----- */
        case 'dl_head_save':
            $fields = [];
            foreach (['deadlines_title' => 255, 'col_event' => 190, 'col_early' => 190, 'col_regular' => 190] as $base => $max) {
                $v = wa_post_langs($base, $max);
                if ($v['en'] === '') {
                    wa_flash('danger', 'English title and all three column headers are required.', $section);
                    wa_back($section);
                }
                $fields += wa_lang_cols($base, $v);
            }
            $ok = wa_update_settings($conn, $fields, 'deadlines_updated_at');
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Title and table headers saved.' : 'Could not save.', $section);
            wa_back($section);

        case 'dl_save':
            $event = wa_post_langs('event', 255);
            $early = wa_post_langs('early', 190);
            $regular = wa_post_langs('regular', 190);
            if ($event['en'] === '' || $early['en'] === '' || $regular['en'] === '') {
                wa_flash('danger', 'English event, early action and regular decision are required.', $section);
                wa_back($section);
            }
            $data = wa_lang_cols('event', $event) + wa_lang_cols('early', $early) + wa_lang_cols('regular', $regular)
                + ['sort_order' => max(1, (int)($_POST['sort_order'] ?? 1)), 'status' => wa_status($_POST['status'] ?? 'Active')];
            $ok = $id > 0 ? wa_update($conn, 'admission_deadlines', $data, $id, ['sort_order'])
                          : wa_insert($conn, 'admission_deadlines', $data, ['sort_order']);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Row saved.' : 'Could not save the row.', $section);
            wa_back($section);

        case 'dl_toggle':
            $ok = wa_exec($conn, "UPDATE admission_deadlines SET status = IF(status = 'Active', 'Inactive', 'Active'), updated_at = NOW() WHERE id = ?", 'i', [$id]);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Status updated.' : 'Could not update the status.', $section);
            wa_back($section);

        case 'dl_delete':
            $ok = wa_exec($conn, "DELETE FROM admission_deadlines WHERE id = ?", 'i', [$id]);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Row deleted.' : 'Could not delete the row.', $section);
            wa_back($section);

        case 'dl_reset':
            $ok = wa_exec($conn, "DELETE FROM admission_deadlines") && wa_insert_deadlines($conn, $WA_DEFAULT_DEADLINES);
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Default 4 rows restored (5 languages).' : 'Could not restore the defaults.', $section);
            wa_back($section);

        /* ----- Notes ----- */
        case 'notes_save':
            $n1 = wa_post_langs('note1');
            $n2 = wa_post_langs('note2');
            if ($n1['en'] === '' || $n2['en'] === '') {
                wa_flash('danger', 'English Paragraph 1 and Paragraph 2 are required.', $section);
                wa_back($section);
            }
            $ok = wa_update_settings($conn, wa_lang_cols('note1', $n1) + wa_lang_cols('note2', $n2)
                + ['notes_status' => wa_status($_POST['notes_status'] ?? 'Active')], 'notes_updated_at');
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Deadline notes saved.' : 'Could not save the notes.', $section);
            wa_back($section);

        case 'notes_reset':
            $ok = wa_update_settings($conn, wa_lang_cols('note1', $WA_DEFAULT_SETTINGS['note1']) + wa_lang_cols('note2', $WA_DEFAULT_SETTINGS['note2'])
                + ['notes_status' => 'Active'], 'notes_updated_at');
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Default notes restored (5 languages).' : 'Could not restore the defaults.', $section);
            wa_back($section);

        /* ----- Form texts ----- */
        case 'labels_save':
        case 'labels_reset':
            $ok = true;
            $order = 0;
            foreach ($WA_LABELS as $key => $info) {
                $order++;
                $values = [];
                foreach (array_keys(wa_langs()) as $l) {
                    $values[$l] = $action === 'labels_reset' ? $info['default'][$l] : trim((string)($_POST['lbl'][$key][$l] ?? ''));
                }
                if ($values['en'] === '') $values['en'] = $info['default']['en'];   // English can never be empty
                $data = ['label_key' => $key] + wa_lang_cols('value', $values) + ['sort_order' => $order];
                $cols = array_keys($data);
                $updates = [];
                foreach ($cols as $c) if ($c !== 'label_key') $updates[] = "`$c` = VALUES(`$c`)";
                $ok = $ok && wa_exec($conn, "INSERT INTO admission_page_labels (`" . implode('`, `', $cols) . "`) VALUES ("
                    . implode(', ', array_fill(0, count($cols), '?')) . ") ON DUPLICATE KEY UPDATE " . implode(', ', $updates),
                    str_repeat('s', count($cols) - 1) . 'i', array_values($data));
            }
            wa_flash($ok ? 'success' : 'danger', $ok
                ? ($action === 'labels_reset' ? 'Default form texts restored (5 languages).' : 'Application form texts saved.')
                : 'Could not save the form texts.', $section);
            wa_back($section);

        /* ----- Applications ----- */
        case 'app_save':
            if (!empty($_POST['do_delete'])) {
                $action = 'app_delete';
            } else {
                $status = (string)($_POST['status'] ?? '');
                if (!in_array($status, $WA_APP_STATUS, true)) {
                    wa_flash('danger', 'Please choose a valid status.', $section);
                    wa_back($section);
                }
                $ok = wa_exec($conn, "UPDATE admission_applications SET status = ?, note = ?, updated_at = NOW() WHERE id = ?", 'ssi',
                    [$status, mb_substr(trim((string)($_POST['note'] ?? '')), 0, 5000), $id]);
                wa_flash($ok ? 'success' : 'danger', $ok ? 'Application updated.' : 'Could not update the application.', $section);
                wa_back($section);
            }
            // no break: "Delete" button inside the details modal

        case 'app_delete':
            $app = wa_rows($conn, "SELECT attachment FROM admission_applications WHERE id = ?", 'i', [$id]);
            $ok = wa_exec($conn, "DELETE FROM admission_applications WHERE id = ?", 'i', [$id]);
            if ($ok && $app) wa_delete_file($app[0]['attachment'], 'uploads/admission-applications/');
            wa_flash($ok ? 'success' : 'danger', $ok ? 'Application deleted.' : 'Could not delete the application.', $section);
            wa_back($section);

        default:
            wa_flash('danger', 'Unknown action.', $section);
            wa_back($section);
    }
}

/* ---------- Load data ---------- */
$waFlash = $_SESSION['wa_flash'] ?? null;
unset($_SESSION['wa_flash']);
$WA_LANGS = wa_langs();

$wa = [];
$waReqs = $waDeadlines = $waApps = [];
$waLabelValues = [];
if ($waDbError === '') {
    $rows = wa_rows($conn, "SELECT * FROM admission_page_settings WHERE id = 1 LIMIT 1");
    if (!$rows) {
        $data = ['id' => 1, 'intro_image' => $WA_DEFAULT_IMAGE];
        foreach ($WA_DEFAULT_SETTINGS as $base => $values) $data += wa_lang_cols($base, $values);
        wa_insert($conn, 'admission_page_settings', $data, ['id']);
        $rows = wa_rows($conn, "SELECT * FROM admission_page_settings WHERE id = 1 LIMIT 1");
    }
    $wa = $rows ? $rows[0] : [];
    $waReqs = wa_rows($conn, "SELECT * FROM admission_requirements ORDER BY sort_order ASC, id ASC");
    $waDeadlines = wa_rows($conn, "SELECT * FROM admission_deadlines ORDER BY sort_order ASC, id ASC");
    $waApps = wa_rows($conn, "SELECT * FROM admission_applications ORDER BY created_at DESC, id DESC LIMIT 2000");

    $stored = [];
    foreach (wa_rows($conn, "SELECT * FROM admission_page_labels") as $r) $stored[$r['label_key']] = $r;
    foreach ($WA_LABELS as $key => $info) {
        foreach (array_keys($WA_LANGS) as $l) {
            $waLabelValues[$key][$l] = isset($stored[$key]) ? (string)($stored[$key]['value_' . $l] ?? '') : $info['default'][$l];
        }
    }
}
$waIntroImage = trim((string)($wa['intro_image'] ?? '')) !== '' ? $wa['intro_image'] : $WA_DEFAULT_IMAGE;
$waNextReq = 1;
foreach ($waReqs as $r) $waNextReq = max($waNextReq, (int)$r['sort_order'] + 1);
$waNextDl = 1;
foreach ($waDeadlines as $r) $waNextDl = max($waNextDl, (int)$r['sort_order'] + 1);
$waAppCounts = array_fill_keys($WA_APP_STATUS, 0);
foreach ($waApps as $r) if (isset($waAppCounts[$r['status']])) $waAppCounts[$r['status']]++;

/* Missing translations of the form texts per language (tab badges). */
$waLabelMissing = array_fill_keys(array_keys($WA_LANGS), 0);
foreach ($waLabelValues as $key => $values) {
    foreach ($values as $l => $v) if ($l !== 'en' && trim($v) === '') $waLabelMissing[$l]++;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <title>Admission &middot; Admin Panel</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Cormorant+Garamond:wght@600;700&display=swap">
  <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
  <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
  <link rel="stylesheet" href="css/style.css">
  <?php
  $favFile = __DIR__ . '/images/fav.png';
  $favUrl  = 'images/fav.png' . (is_file($favFile) ? '?v=' . filemtime($favFile) : '');
  ?>
  <link rel="icon" type="image/png" href="<?= $favUrl ?>">
  <link rel="shortcut icon" type="image/png" href="<?= $favUrl ?>">
  <link rel="apple-touch-icon" href="<?= $favUrl ?>">
  <link rel="stylesheet" href="assets/css/all.min.css">

<style>
/* ===== Modern admin styling (scoped to .bd-*) ===== */
:root {
    --bd-bg: #ffffff;
    --bd-surface: #fff;
    --bd-border: #eadfd8;
    --bd-border-strong: #e2d4cb;
    --bd-text: #2a1218;
    --bd-muted: #8a7a7f;
    --bd-primary: #8f1a40;
    --bd-primary-600: #6b0f2b;
    --bd-primary-soft: #fbeaf0;
    --bd-success: #16a34a;
    --bd-danger: #e11d48;
    --bd-radius: 16px;
    --bd-shadow: 0 1px 2px rgba(107, 15, 43, .04), 0 8px 24px -12px rgba(107, 15, 43, .10);
}

.main-panel .content-wrapper.bd-wrapper {
    background: var(--bd-bg);
    font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
    color: var(--bd-text);
    padding: 28px 32px 0;
}

.bd-page {
    max-width: 1280px;
    margin: 0 auto;
}

.bd-page * {
    box-sizing: border-box;
}

/* Header */
.bd-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}

.bd-crumbs {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12.5px;
    color: var(--bd-muted);
    margin-bottom: 10px;
    flex-wrap: wrap;
}

.bd-crumbs a {
    color: var(--bd-muted);
    text-decoration: none;
}

.bd-crumbs a:hover {
    color: var(--bd-primary);
}

.bd-crumbs .fa-chevron-right {
    font-size: 9px;
    opacity: .6;
}

.bd-crumbs strong {
    color: var(--bd-text);
    font-weight: 600;
}

.bd-h1 {
    font-size: 28px;
    font-weight: 700;
    letter-spacing: -.02em;
    margin: 0 0 4px;
    color: var(--bd-text);
}

.bd-sub {
    margin: 0;
    color: var(--bd-muted);
    font-size: 14px;
}

.bd-status {
    display: flex;
    align-items: center;
    gap: 12px;
    background: var(--bd-surface);
    border: 1px solid var(--bd-border);
    padding: 8px 8px 8px 14px;
    border-radius: 999px;
    box-shadow: var(--bd-shadow);
}

.bd-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 600;
}

.bd-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: currentColor;
    position: relative;
}

.bd-pill.is-active {
    color: var(--bd-success);
}

.bd-pill.is-active .bd-dot::after {
    content: "";
    position: absolute;
    inset: -4px;
    border-radius: 50%;
    background: currentColor;
    opacity: .25;
    animation: bdPulse 1.8s infinite;
}

.bd-pill.is-inactive {
    color: var(--bd-danger);
}

@keyframes bdPulse {
    0% {
        transform: scale(.6);
        opacity: .4;
    }

    100% {
        transform: scale(1.6);
        opacity: 0;
    }
}

.bd-switch-form {
    margin: 0;
}

.bd-switch {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    border: 0;
    background: #f6ece4;
    color: var(--bd-text);
    padding: 6px 14px 6px 8px;
    border-radius: 999px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    transition: background .2s;
}

.bd-switch:hover {
    background: #efe2d8;
}

.bd-switch-track {
    width: 34px;
    height: 20px;
    border-radius: 999px;
    background: #d9cbc2;
    position: relative;
    transition: background .2s;
}

.bd-switch-thumb {
    position: absolute;
    top: 2px;
    left: 2px;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #fff;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
    transition: transform .2s;
}

.bd-switch.on .bd-switch-track {
    background: var(--bd-success);
}

.bd-switch.on .bd-switch-thumb {
    transform: translateX(14px);
}

/* Layout */
.bd-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 380px;
    gap: 24px;
    align-items: start;
}

.bd-aside {
    display: flex;
    flex-direction: column;
    gap: 24px;
}

@media (max-width: 1199px) {
    .bd-layout {
        grid-template-columns: 1fr;
    }
}

/* Cards */
.bd-card {
    background: var(--bd-surface);
    border: 1px solid var(--bd-border);
    border-radius: var(--bd-radius);
    padding: 24px;
    box-shadow: var(--bd-shadow);
}

.bd-card-head {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 20px;
}

.bd-card-head h2 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
    color: var(--bd-text);
    letter-spacing: -.01em;
}

.bd-card-head p {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--bd-muted);
}

.bd-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 17px;
    flex: none;
}

.bd-icon-blue {
    background: #fbeaf0;
    color: #8f1a40;
}

.bd-icon-violet {
    background: #f3e8ee;
    color: #6b0f2b;
}

.bd-icon-green {
    background: #dcf7e6;
    color: #16a34a;
}

.bd-icon-pink {
    background: #ffe4ee;
    color: #e11d48;
}

/* Tabs */
.bd-tabs {
    display: flex;
    gap: 4px;
    padding: 4px;
    background: #f6ece4;
    border-radius: 12px;
    margin-bottom: 24px;
    overflow-x: auto;
    scrollbar-width: none;
}

.bd-tabs::-webkit-scrollbar {
    display: none;
}

.bd-tab {
    flex: 1 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: 0;
    background: transparent;
    padding: 9px 16px;
    border-radius: 9px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--bd-muted);
    cursor: pointer;
    white-space: nowrap;
    transition: all .15s;
}

.bd-tab:hover {
    color: var(--bd-text);
}

.bd-tab-code {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .05em;
    padding: 2px 6px;
    border-radius: 6px;
    background: rgba(107, 15, 43, .07);
}

.bd-tab.active {
    background: #fff;
    color: var(--bd-primary);
    box-shadow: 0 1px 3px rgba(107, 15, 43, .12);
}

.bd-tab.active .bd-tab-code {
    background: var(--bd-primary-soft);
    color: var(--bd-primary);
}

.bdr-panel {
    display: none;
    animation: bdFade .25s ease;
}

.bdr-panel.active {
    display: block;
}

@keyframes bdFade {
    from {
        opacity: 0;
        transform: translateY(4px);
    }

    to {
        opacity: 1;
        transform: none;
    }
}

/* Field groups */
.bd-group + .bd-group {
    margin-top: 26px;
    padding-top: 24px;
    border-top: 1px dashed var(--bd-border);
}

.bd-group-title {
    font-size: 11.5px;
    text-transform: uppercase;
    letter-spacing: .08em;
    color: var(--bd-muted);
    font-weight: 700;
    margin: 0 0 14px;
}

.bd-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px 18px;
}

.bd-stack {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

@media (max-width: 767px) {
    .bd-grid {
        grid-template-columns: 1fr;
    }

    .main-panel .content-wrapper.bd-wrapper {
        padding: 20px 14px 0;
    }

    .bd-card {
        padding: 18px;
    }
}

/* Inputs */
.bd-field label {
    display: block;
    font-size: 12.5px;
    font-weight: 600;
    color: #4a3a3f;
    margin-bottom: 6px;
}

.bd-field input[type=text] {
    width: 100%;
    height: 42px;
    padding: 0 14px;
    border: 1px solid var(--bd-border-strong);
    border-radius: 10px;
    background: #fff;
    font-size: 14px;
    color: var(--bd-text);
    transition: border-color .15s, box-shadow .15s;
    outline: 0;
}

.bd-field input[type=text]:hover {
    border-color: #cdb9ad;
}

.bd-field input[type=text]:focus {
    border-color: var(--bd-primary);
    box-shadow: 0 0 0 4px rgba(143, 26, 64, .14);
}

.bd-input-icon {
    position: relative;
}

.bd-input-icon > i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #a89a9e;
    font-size: 14px;
    width: 16px;
    text-align: center;
    pointer-events: none;
    transition: color .15s;
}

.bd-input-icon input {
    padding-left: 40px !important;
}

.bd-input-icon:focus-within > i {
    color: var(--bd-primary);
}

.bd-social-facebook:focus-within > i {
    color: #1877f2;
}

.bd-social-instagram:focus-within > i {
    color: #e4405f;
}

.bd-social-linkedin:focus-within > i {
    color: #0a66c2;
}

.bd-social-pinterest:focus-within > i {
    color: #e60023;
}

.bd-social-youtube:focus-within > i {
    color: #ff0000;
}

/* Dropzone */
.bd-drop {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    position: relative;
    overflow: hidden;
    min-height: 190px;
    border: 2px dashed var(--bd-border-strong);
    border-radius: 14px;
    background: #fffdfb;
    cursor: pointer;
    margin: 0;
    transition: all .2s;
    text-align: center;
}

.bd-drop:hover,
.bd-drop.drag {
    border-color: var(--bd-primary);
    background: var(--bd-primary-soft);
}

.bd-drop-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    color: var(--bd-muted);
    padding: 24px;
}

.bd-drop-empty i {
    font-size: 30px;
    color: var(--bd-primary);
    margin-bottom: 8px;
}

.bd-drop-empty strong {
    color: var(--bd-text);
    font-size: 14px;
}

.bd-drop-empty small {
    font-size: 12px;
}

.bd-drop.has-image {
    border-style: solid;
    border-color: var(--bd-border);
    background: #2a1218;
    min-height: 0;
}

.bd-preview {
    display: block;
    width: 100%;
    max-height: 260px;
    object-fit: cover;
}

.bd-drop-change {
    position: absolute;
    right: 10px;
    bottom: 10px;
    background: rgba(15, 15, 20, .72);
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    padding: 7px 12px;
    border-radius: 8px;
    backdrop-filter: blur(4px);
    opacity: 0;
    transform: translateY(4px);
    transition: all .2s;
}

.bd-drop.has-image:hover .bd-drop-change {
    opacity: 1;
    transform: none;
}

.bd-filename {
    margin: 10px 2px 0;
    font-size: 12px;
    color: var(--bd-muted);
    word-break: break-all;
}

.bd-filename i {
    color: var(--bd-success);
    margin-right: 6px;
}

/* Buttons */
.bd-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 42px;
    padding: 0 20px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    transition: all .15s;
    font-family: inherit;
}

.bd-btn-block {
    width: 100%;
    margin-top: 14px;
}

.bd-btn-primary {
    background: var(--bd-primary);
    color: #fff;
    box-shadow: 0 6px 16px -6px rgba(143, 26, 64, .6);
}

.bd-btn-primary:hover {
    background: var(--bd-primary-600);
    color: #fff;
    transform: translateY(-1px);
}

.bd-btn-ghost {
    background: #fff;
    color: #4a3a3f;
    border-color: var(--bd-border-strong);
}

.bd-btn-ghost:hover {
    background: #f6ece4;
    color: #2a1218;
}

.bd-btn-danger-soft {
    background: #fff1f2;
    color: var(--bd-danger);
    border-color: #fecdd3;
}

.bd-btn-danger-soft:hover {
    background: var(--bd-danger);
    color: #fff;
    border-color: var(--bd-danger);
}

/* Sticky action bar */
.bd-actionbar {
    position: sticky;
    bottom: 0;
    z-index: 20;
    margin: 28px -32px 0;
    padding: 14px 32px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    background: rgba(255, 255, 255, .85);
    backdrop-filter: saturate(180%) blur(12px);
    border-top: 1px solid var(--bd-border);
}

.bd-actions {
    display: flex;
    gap: 10px;
    margin-left: auto;
}

.bd-dirty {
    font-size: 13px;
    font-weight: 600;
    color: #b45309;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.bd-dirty i {
    font-size: 8px;
    color: #f59e0b;
}

@media (max-width: 767px) {
    .bd-actionbar {
        margin: 24px -14px 0;
        padding: 12px 14px;
    }
}

/* Toasts */
.bd-toasts {
    position: fixed;
    top: 84px;
    right: 24px;
    z-index: 1100;
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-width: calc(100vw - 32px);
}

.bd-toast {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 280px;
    max-width: 420px;
    padding: 14px 16px;
    border-radius: 12px;
    background: #fff;
    border: 1px solid var(--bd-border);
    box-shadow: 0 12px 32px -8px rgba(107, 15, 43, .25);
    font-size: 14px;
    font-weight: 500;
    animation: bdSlide .35s cubic-bezier(.2, .8, .2, 1);
}

.bd-toast > i:first-child {
    font-size: 18px;
}

.bd-toast-success {
    border-left: 4px solid var(--bd-success);
}

.bd-toast-success > i:first-child {
    color: var(--bd-success);
}

.bd-toast-error {
    border-left: 4px solid var(--bd-danger);
}

.bd-toast-error > i:first-child {
    color: var(--bd-danger);
}

.bd-toast span {
    flex: 1;
}

.bd-toast-close {
    border: 0;
    background: transparent;
    font-size: 20px;
    line-height: 1;
    color: var(--bd-muted);
    cursor: pointer;
    padding: 0 2px;
}

.bd-toast.leaving {
    opacity: 0;
    transform: translateX(20px);
    transition: all .3s;
}

@keyframes bdSlide {
    from {
        opacity: 0;
        transform: translateX(30px);
    }

    to {
        opacity: 1;
        transform: none;
    }
}

/* ---- additions for footer / department pages ---- */
.bd-col {
    display: flex;
    flex-direction: column;
    gap: 24px;
    min-width: 0;
}

.bd-span-2 {
    grid-column: 1 / -1;
}

.bd-icon-amber {
    background: #fef3c7;
    color: #d97706;
}

.bd-field input[type=email],
.bd-field input[type=url],
.bd-field textarea {
    width: 100%;
    padding: 0 14px;
    border: 1px solid var(--bd-border-strong);
    border-radius: 10px;
    background: #fff;
    font-size: 14px;
    color: var(--bd-text);
    transition: border-color .15s, box-shadow .15s;
    outline: 0;
    font-family: inherit;
}

.bd-field input[type=email],
.bd-field input[type=url] {
    height: 42px;
}

.bd-field textarea {
    padding: 10px 14px;
    line-height: 1.5;
    resize: vertical;
    min-height: 64px;
}

.bd-field input[type=email]:hover,
.bd-field input[type=url]:hover,
.bd-field textarea:hover {
    border-color: #cdb9ad;
}

.bd-field input[type=email]:focus,
.bd-field input[type=url]:focus,
.bd-field textarea:focus {
    border-color: var(--bd-primary);
    box-shadow: 0 0 0 4px rgba(143, 26, 64, .14);
}

.bd-help {
    display: block;
    margin-top: 6px;
    font-size: 12px;
    color: var(--bd-muted);
    line-height: 1.45;
}

.bd-group-title i {
    margin-right: 6px;
    color: var(--bd-primary);
}

.bd-drop-dark.has-image {
    background: #2a1218;
}

.bd-drop-dark {
    min-height: 150px;
}

.bd-preview-logo {
    max-height: 130px;
    width: auto;
    max-width: 80%;
    object-fit: contain;
    padding: 22px 0;
}

.of-active {
    color: var(--bd-success);
}

.of-inactive {
    color: var(--bd-danger);
}

/* Form toggle */
.bd-toggle {
    display: flex;
    align-items: center;
    gap: 14px;
    cursor: pointer;
    margin: 0 0 4px;
    padding: 12px 14px;
    border: 1px solid var(--bd-border);
    border-radius: 12px;
    background: #fffdfb;
}

.bd-toggle input {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
}

.bd-toggle-track {
    width: 44px;
    height: 26px;
    border-radius: 999px;
    background: #d9cbc2;
    position: relative;
    flex: none;
    transition: background .2s;
}

.bd-toggle-thumb {
    position: absolute;
    top: 3px;
    left: 3px;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: #fff;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
    transition: transform .2s;
}

.bd-toggle input:checked + .bd-toggle-track {
    background: var(--bd-success);
}

.bd-toggle input:checked + .bd-toggle-track .bd-toggle-thumb {
    transform: translateX(18px);
}

.bd-toggle input:focus-visible + .bd-toggle-track {
    outline: 3px solid rgba(22, 163, 74, .25);
    outline-offset: 2px;
}

.bd-toggle-text {
    display: flex;
    flex-direction: column;
    line-height: 1.3;
}

.bd-toggle-text strong {
    font-size: 14px;
}

.bd-toggle-text small {
    font-size: 12px;
    color: var(--bd-muted);
}

.bd-event-fields {
    margin-top: 18px;
    transition: opacity .2s;
}

.bd-event-fields.is-off {
    opacity: .45;
}

/* Department chips */
.bd-toolbar {
    display: flex;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    padding: 16px 20px;
    margin-bottom: 24px;
}

.bd-toolbar-label {
    display: flex;
    align-items: center;
    gap: 12px;
}

.bd-toolbar-label strong {
    display: block;
    font-size: 14px;
}

.bd-toolbar-label small {
    display: block;
    font-size: 12px;
    color: var(--bd-muted);
}

.bd-toolbar .bd-icon {
    width: 38px;
    height: 38px;
    font-size: 15px;
}

.bd-chips {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.bd-chip {
    padding: 8px 16px;
    border-radius: 999px;
    border: 1px solid var(--bd-border-strong);
    background: #fff;
    color: #4a3a3f;
    font-size: 13.5px;
    font-weight: 600;
    text-decoration: none;
    transition: all .15s;
}

.bd-chip:hover {
    border-color: var(--bd-primary);
    color: var(--bd-primary);
    text-decoration: none;
}

.bd-chip.active {
    background: var(--bd-primary);
    border-color: var(--bd-primary);
    color: #fff;
    box-shadow: 0 6px 16px -6px rgba(143, 26, 64, .6);
}

.bd-chip.active:hover {
    color: #fff;
}

/* page-specific additions */
.bd-icon-red {
    background: #ffe4e6;
    color: #e11d48;
}

.bd-hint {
    margin: 12px 2px 0;
    font-size: 12px;
    color: var(--bd-muted);
    line-height: 1.5;
}

.bd-mt {
    margin-top: 18px;
}

.bd-danger-card {
    border-color: #fecdd3;
}

.bd-danger-card .bd-card-head {
    margin-bottom: 16px;
}

.bd-btn-flush {
    margin-top: 0;
}

/* ---- additions for home / notice footer pages ---- */
.bd-section-gap {
    margin-top: 24px;
}

.bd-muted {
    color: var(--bd-muted);
    font-weight: 500;
    font-size: 13px;
}

.bd-field select,
.bd-field input[type=number] {
    width: 100%;
    height: 42px;
    padding: 0 14px;
    border: 1px solid var(--bd-border-strong);
    border-radius: 10px;
    background: #fff;
    font-size: 14px;
    color: var(--bd-text);
    transition: border-color .15s, box-shadow .15s;
    outline: 0;
    font-family: inherit;
}

.bd-field select {
    padding-right: 34px;
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 14px center;
}

.bd-field select:hover,
.bd-field input[type=number]:hover {
    border-color: #cdb9ad;
}

.bd-field select:focus,
.bd-field input[type=number]:focus {
    border-color: var(--bd-primary);
    box-shadow: 0 0 0 4px rgba(143, 26, 64, .14);
}

/* Tables */
.bd-table-wrap {
    overflow-x: auto;
    border: 1px solid var(--bd-border);
    border-radius: 12px;
}

.bd-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
    min-width: 560px;
}

.bd-table th {
    background: #fbf6f2;
    color: var(--bd-muted);
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .06em;
    text-align: left;
    padding: 12px 14px;
    white-space: nowrap;
}

.bd-table td {
    padding: 12px 14px;
    border-top: 1px solid var(--bd-border);
    vertical-align: middle;
    color: var(--bd-text);
}

.bd-table tbody tr:hover td {
    background: #fffdfb;
}

.bd-table tr.is-editing td {
    background: var(--bd-primary-soft);
}

.bd-th-actions,
.bd-td-actions {
    text-align: right;
    white-space: nowrap;
}

.bd-td-actions {
    display: table-cell;
}

.bd-td-actions > * {
    display: inline-block;
    vertical-align: middle;
    margin-left: 4px;
}

.bd-inline {
    display: inline;
    margin: 0;
}

.bd-empty {
    text-align: center;
    color: var(--bd-muted);
    padding: 30px 14px !important;
}

.bd-empty a {
    color: var(--bd-primary);
    font-weight: 600;
}

.bd-url {
    display: inline-block;
    max-width: 220px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: bottom;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 12.5px;
    color: #4a3a3f;
}

.bd-thumb {
    width: 64px;
    height: 46px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid var(--bd-border);
    display: block;
}

.bd-tag {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.bd-tag-blue {
    background: #fbeaf0;
    color: #8f1a40;
}

.bd-tag-amber {
    background: #fef3c7;
    color: #b45309;
}

.bd-st {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    border: 0;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: filter .15s;
    font-family: inherit;
}

.bd-st:hover {
    filter: brightness(.95);
}

.bd-st.on {
    background: #dcfce7;
    color: #15803d;
}

.bd-st.off {
    background: #f6ece4;
    color: #8a7a7f;
}

.bd-icon-btn {
    width: 34px;
    height: 34px;
    display: inline-grid;
    place-items: center;
    border-radius: 9px;
    border: 1px solid var(--bd-border-strong);
    background: #fff;
    color: #4a3a3f;
    cursor: pointer;
    text-decoration: none;
    transition: all .15s;
    padding: 0;
    font-size: 13px;
}

.bd-icon-btn:hover {
    background: var(--bd-primary-soft);
    border-color: var(--bd-primary);
    color: var(--bd-primary);
    text-decoration: none;
}

.bd-icon-btn.danger:hover {
    background: #fff1f2;
    border-color: #fecdd3;
    color: var(--bd-danger);
}

/* Card head with button, small buttons, misc */
.bd-card-head .bd-head-btn {
    margin-left: auto;
}

.bd-btn-sm {
    height: 36px;
    padding: 0 14px;
    font-size: 13px;
}

.bd-hint-top {
    margin: -4px 2px 16px;
}

.bd-hint a {
    color: var(--bd-primary);
    font-weight: 600;
}

.bd-inline-alert {
    display: flex;
    gap: 10px;
    align-items: center;
    padding: 12px 14px;
    margin-bottom: 14px;
    border-radius: 10px;
    background: #fff1f2;
    border: 1px solid #fecdd3;
    color: #be123c;
    font-size: 13.5px;
}

.bd-form-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    margin-top: 20px;
    flex-wrap: wrap;
}

.bd-tabs-sm {
    margin: 18px 0 16px;
    padding: 3px;
}

.bd-tabs-sm .bd-tab {
    padding: 7px 12px;
    font-size: 12.5px;
    flex: 1;
}

/* Logo preview background switch */
.bd-seg {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 12px;
    font-size: 12px;
    color: var(--bd-muted);
}

.bd-seg button {
    border: 1px solid var(--bd-border-strong);
    background: #fff;
    color: #4a3a3f;
    border-radius: 8px;
    padding: 4px 12px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.bd-seg button.active {
    background: var(--bd-primary);
    border-color: var(--bd-primary);
    color: #fff;
}

.bd-drop-logo.has-image {
    background: #f6ece4;
    min-height: 150px;
}

.bd-drop-logo.dark.has-image {
    background: #2a1218;
}

.bd-drop-logo {
    min-height: 150px;
}

/* ---- additions for canvas / mobile menu / admission pages ---- */
.bd-sticky {
    position: sticky;
    top: 84px;
}

@media (max-width: 1199px) {
    .bd-sticky {
        position: static;
    }
}

.bd-header-actions {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.bd-header-actions .bd-switch-form {
    margin: 0;
}

.bd-actionbar-inline {
    margin: 4px 0 0;
    padding: 12px 16px;
    bottom: 12px;
    border: 1px solid var(--bd-border);
    border-radius: 14px;
    box-shadow: 0 8px 24px -12px rgba(107, 15, 43, .25);
}

@media (max-width: 767px) {
    .bd-actionbar-inline {
        margin: 4px 0 0;
        padding: 12px 14px;
    }
}

.bd-group-head {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}

.bd-group-head .bd-group-title {
    margin: 0;
}

.bd-group-head .bd-help {
    margin: 0;
}

.bd-group-flush {
    margin-top: 22px;
}

.bd-req {
    color: var(--bd-danger);
    font-weight: 700;
}

.bd-opt {
    color: #a89a9e;
    font-weight: 500;
    font-size: 12px;
}

.bd-badge {
    display: inline-block;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    padding: 1px 7px;
    line-height: 1.5;
}

.bd-badge-warn {
    background: #fde68a;
    color: #92400e;
}

.bd-badge-ok {
    background: #dcfce7;
    color: #166534;
}

.bd-badge-req {
    background: rgba(107, 15, 43, .07);
    color: var(--bd-danger);
}

.bd-tab.active .bd-badge-warn,
.bd-tab.active .bd-badge-ok {
    filter: none;
}

.bd-toast-list {
    margin: 6px 0 0 16px;
    padding: 0;
    font-size: 13px;
    font-weight: 400;
}

.bd-toast span ul {
    list-style: disc;
}

.bd-drop-soft.has-image {
    background: #f6ece4;
    min-height: 120px;
}

.bd-note-card .bd-card-head {
    margin-bottom: 12px;
}

.bd-branch {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.bd-branch-icon {
    font-size: 10px;
    color: #a89a9e;
}

.bd-img-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    align-items: start;
}

@media (max-width: 767px) {
    .bd-img-row {
        grid-template-columns: 1fr;
    }
}

.ars-img-preview {
    width: 100%;
    height: 170px;
    border-radius: 12px;
    border: 1px dashed #d9cbc2;
    background: #3a3a3a center / cover no-repeat;
    position: relative;
    overflow: hidden;
}

.ars-img-preview span {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-weight: 600;
    font-size: 13px;
    text-align: center;
    padding: 10px;
}

[data-ars-pane][hidden],
[data-ars-prev][hidden] {
    display: none !important;
}

/* Live preview (mirrors the website sidebar) */
.ars-prev {
    font-family: inherit;
    margin-top: 6px;
}

.ars-prev-menu {
    border: 1px solid #e7e7e7;
    background: #fff;
    margin-bottom: 18px;
}

.ars-prev-menu h5 {
    font-size: 19px;
    font-weight: 600;
    margin: 0;
    padding: 14px 16px;
    border-bottom: 1px solid #ececec;
    font-family: Georgia, "Times New Roman", serif;
    color: #111;
}

.ars-prev-menu ul {
    margin: 0;
    padding: 0;
}

.ars-prev-menu li {
    list-style: none;
    border-bottom: 1px solid #f0f0f0;
    padding: 11px 16px;
    font-size: 14px;
    color: #1f2937;
    display: flex;
    gap: 10px;
    align-items: center;
}

.ars-prev-menu li:last-child {
    border-bottom: 0;
}

.ars-prev-info {
    background: #8b0c23;
    color: #fff;
    padding: 26px 20px;
    text-align: center;
    margin-bottom: 18px;
}

.ars-prev-info h5 {
    color: #fff;
    font-family: Georgia, "Times New Roman", serif;
    font-size: 20px;
    margin: 0 0 6px;
}

.ars-prev-info .ars-p-sub {
    font-family: Georgia, "Times New Roman", serif;
    font-size: 16px;
    margin: 0 0 18px;
}

.ars-prev-info .ars-p-contact h5 {
    font-size: 17px;
    margin-top: 4px;
}

.ars-prev-info .ars-p-contact a {
    display: block;
    color: #fff;
    font-size: 14px;
    text-decoration: none;
    margin: 2px 0;
    word-break: break-all;
}

.ars-prev-info .ars-p-social {
    margin-top: 18px;
}

.ars-prev-info .ars-p-icons {
    display: flex;
    justify-content: center;
    gap: 18px;
    font-size: 18px;
    flex-wrap: wrap;
}

.ars-prev-event {
    background: #333 center / cover no-repeat;
    color: #fff;
    padding: 14px;
}

.ars-prev-event-inner {
    border: 1px solid rgba(255, 255, 255, .18);
    padding: 22px 18px;
    text-align: center;
}

.ars-prev-event .ars-p-notice {
    font-weight: 600;
    font-size: 14px;
    margin: 0 0 14px;
    color: #fff;
}

.ars-prev-event h4 {
    color: #fff;
    font-family: Georgia, "Times New Roman", serif;
    font-size: 24px;
    line-height: 1.2;
    margin: 0 0 14px;
}

.ars-prev-event .ars-p-meta {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 6px 14px;
    font-size: 13px;
    margin-bottom: 16px;
}

.ars-prev-event .ars-p-btn {
    display: inline-block;
    background: #fff;
    color: #111;
    padding: 10px 18px;
    font-weight: 600;
    font-size: 14px;
}

.ars-prev-off {
    opacity: .45;
    filter: grayscale(.6);
}

/* ---- additions for events pages ---- */
.bd-icon-slate {
    background: #f1e8e2;
    color: #4a3a3f;
}

.bd-icon-red {
    background: #ffe4e6;
    color: #e11d48;
}

.bd-btn-danger {
    background: var(--bd-danger);
    color: #fff;
    box-shadow: 0 6px 16px -6px rgba(225, 29, 72, .6);
}

.bd-btn-danger:hover {
    background: #be123c;
    color: #fff;
}

.bd-nowrap {
    white-space: nowrap;
}

.bd-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.bd-stat {
    display: flex;
    align-items: center;
    gap: 14px;
    background: #fff;
    border: 1px solid var(--bd-border);
    border-radius: var(--bd-radius);
    padding: 16px 20px;
    box-shadow: var(--bd-shadow);
}

.bd-stat strong {
    display: block;
    font-size: 26px;
    line-height: 1.1;
    letter-spacing: -.02em;
}

.bd-stat span:not(.bd-icon) {
    font-size: 12.5px;
    color: var(--bd-muted);
    font-weight: 500;
}

@media (max-width: 640px) {
    .bd-stats {
        grid-template-columns: 1fr;
    }
}

.bd-cell-title {
    font-weight: 700;
    line-height: 1.4;
    max-width: 460px;
}

.bd-cell-sub {
    color: var(--bd-muted);
    font-size: 12.5px;
    margin-top: 3px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.bd-langs {
    display: flex;
    gap: 5px;
    margin-top: 8px;
    flex-wrap: wrap;
}

.bd-lang {
    font-size: 10.5px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 6px;
    background: #dcfce7;
    color: #15803d;
}

.bd-lang.miss {
    background: #f3e9e2;
    color: #a89a9e;
}

.bd-avatar {
    width: 52px;
    height: 52px;
    border-radius: 50%;
    object-fit: cover;
    border: 1px solid var(--bd-border);
    background: #f6ece4;
    display: block;
}

.bd-empty-icon {
    display: block;
    font-size: 34px;
    color: #d9cbc2;
    margin-bottom: 10px;
}

.bd-fill {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #d9cbc2;
    margin-left: 2px;
}

.bd-tab.filled .bd-fill {
    background: #16a34a;
}

.bd-grid-3 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.bd-span-3 {
    grid-column: 1 / -1;
}

@media (max-width: 767px) {
    .bd-grid-3 {
        grid-template-columns: 1fr;
    }
}

.bd-field textarea.bd-tall {
    min-height: 260px;
}

.bd-check {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 12px;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
}

.bd-check input {
    width: 17px;
    height: 17px;
}

/* Side picture box (events) */
.bd-side {
    border: 1px solid var(--bd-border);
    border-radius: 14px;
    padding: 16px;
    align-self: start;
    background: #fffdfb;
}

.bd-side h4 {
    margin: 0 0 12px;
    font-size: 14px;
    font-weight: 700;
}

.bd-pv {
    width: 100%;
    aspect-ratio: 3 / 2;
    border-radius: 10px;
    background: #f3e9e2;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #a89a9e;
    font-size: 30px;
    margin-bottom: 12px;
}

.bd-pv img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.bd-pv-wide {
    aspect-ratio: 16 / 5;
}

.bd-pv-square {
    aspect-ratio: 1 / 1;
    max-width: 200px;
    margin-left: auto;
    margin-right: auto;
}

.bd-banner-box {
    max-width: 520px;
}

/* Segmented radio (Show / Hide) */
.bd-radio-seg {
    display: flex;
    gap: 4px;
    padding: 4px;
    background: #f6ece4;
    border-radius: 10px;
    height: 42px;
}

.bd-radio-seg label {
    flex: 1;
    margin: 0;
    cursor: pointer;
}

.bd-radio-seg input {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
}

.bd-radio-seg span {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 100%;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    color: var(--bd-muted);
    transition: all .15s;
}

.bd-radio-seg input:checked + span {
    background: #fff;
    color: var(--bd-primary);
    box-shadow: 0 1px 3px rgba(107, 15, 43, .12);
}

.bd-radio-seg input:focus-visible + span {
    outline: 2px solid var(--bd-primary);
}

/* Modals */
.bd-modal {
    position: fixed;
    inset: 0;
    z-index: 2000;
    display: none;
    align-items: flex-start;
    justify-content: center;
    padding: 5vh 16px;
    background: rgba(0, 0, 0, .5);
    overflow-y: auto;
}

.bd-modal.open {
    display: flex;
}

.bd-dialog {
    background: #fff;
    border-radius: 18px;
    width: 100%;
    max-width: 960px;
    box-shadow: 0 30px 80px rgba(107, 15, 43, .35);
    animation: bdIn .18s ease-out;
    font-family: 'Inter', system-ui, sans-serif;
    color: var(--bd-text);
}

.bd-dialog.md {
    max-width: 720px;
}

.bd-dialog.sm {
    max-width: 440px;
}

@keyframes bdIn {
    from {
        opacity: 0;
        transform: translateY(10px) scale(.985);
    }

    to {
        opacity: 1;
        transform: none;
    }
}

.bd-dialog * {
    box-sizing: border-box;
}

.bd-mh {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 18px 26px;
    border-bottom: 1px solid var(--bd-border);
}

.bd-mh h3 {
    margin: 0;
    font-size: 18px;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--bd-text);
}

.bd-mh .bd-icon {
    width: 38px;
    height: 38px;
    font-size: 15px;
}

.bd-x {
    border: 0;
    background: #f6ece4;
    width: 38px;
    height: 38px;
    border-radius: 50%;
    cursor: pointer;
    font-size: 15px;
    color: #4a3a3f;
}

.bd-x:hover {
    background: #ecdfd5;
}

.bd-mb {
    padding: 24px 26px;
}

.bd-mf {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 16px 26px;
    border-top: 1px solid var(--bd-border);
    background: #fffdfb;
    border-radius: 0 0 18px 18px;
}

.bd-modal-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 260px;
    gap: 24px;
}

.bd-modal-row {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-top: 6px;
    padding-top: 20px;
    border-top: 1px dashed var(--bd-border);
}

.bd-modal-row-2 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.bd-modal-text {
    margin: 0;
    line-height: 1.6;
    color: #4a3a3f;
}

@media (max-width: 860px) {
    .bd-modal-grid {
        grid-template-columns: 1fr;
    }

    .bd-modal-row {
        grid-template-columns: 1fr 1fr;
    }

    .bd-mh,
    .bd-mb,
    .bd-mf {
        padding-left: 18px;
        padding-right: 18px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .bd-dialog {
        animation: none;
    }
}

/* Details page: picker, section nav, labels */
.bd-picker-card {
    padding: 16px 20px;
    margin-bottom: 16px;
}

.bd-picker {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}

.bd-picker-main {
    flex: 1;
    min-width: 240px;
}

.bd-picker-main label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: var(--bd-muted);
    text-transform: uppercase;
    letter-spacing: .06em;
    margin: 0 0 6px;
}

.bd-picker-main select {
    width: 100%;
    height: 42px;
    padding: 0 34px 0 14px;
    border: 1px solid var(--bd-border-strong);
    border-radius: 10px;
    background: #fff;
    font-size: 14px;
    font-weight: 600;
    color: var(--bd-text);
    outline: 0;
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 14px center;
}

.bd-picker-main select:focus {
    border-color: var(--bd-primary);
    box-shadow: 0 0 0 4px rgba(143, 26, 64, .14);
}

.bd-picker-meta {
    display: flex;
    gap: 16px;
    color: var(--bd-muted);
    font-size: 13px;
    font-weight: 600;
    flex-wrap: wrap;
}

.bd-picker-meta i {
    margin-right: 6px;
}

.bd-secnav {
    position: sticky;
    top: 70px;
    z-index: 30;
    display: flex;
    gap: 6px;
    padding: 6px;
    margin-bottom: 24px;
    background: rgba(255, 255, 255, .92);
    backdrop-filter: saturate(180%) blur(10px);
    border: 1px solid var(--bd-border);
    border-radius: 14px;
    box-shadow: var(--bd-shadow);
    overflow-x: auto;
    scrollbar-width: none;
}

.bd-secnav::-webkit-scrollbar {
    display: none;
}

.bd-secnav a {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 600;
    color: #4a3a3f;
    text-decoration: none;
    white-space: nowrap;
    transition: all .15s;
}

.bd-secnav a span {
    display: inline-grid;
    place-items: center;
    width: 20px;
    height: 20px;
    border-radius: 6px;
    background: #f3e9e2;
    font-size: 11px;
    font-weight: 700;
}

.bd-secnav a:hover {
    background: #f6ece4;
    color: var(--bd-text);
    text-decoration: none;
}

.bd-secnav a.active {
    background: var(--bd-primary-soft);
    color: var(--bd-primary);
}

.bd-secnav a.active span {
    background: var(--bd-primary);
    color: #fff;
}

.bd-section {
    display: block;
    margin-bottom: 24px;
    scroll-margin-top: 130px;
}

.bd-section > .bd-card {
    margin-bottom: 0;
}

.bd-card-head h2 .bd-tag {
    margin-left: 8px;
    vertical-align: middle;
    font-size: 11px;
}

.bd-card-head p a {
    color: var(--bd-primary);
    font-weight: 600;
}

.bd-label-row {
    display: grid;
    grid-template-columns: 220px minmax(0, 1fr);
    gap: 16px;
    align-items: center;
    padding: 10px 0;
    border-bottom: 1px solid #f1e8e2;
}

.bd-label-row:last-of-type {
    border-bottom: 0;
}

.bd-label-row b {
    font-size: 13.5px;
}

.bd-label-row small {
    display: block;
    color: var(--bd-muted);
    font-weight: 500;
    margin-top: 2px;
    word-break: break-word;
}

.bd-label-row input {
    width: 100%;
    height: 42px;
    padding: 0 14px;
    border: 1px solid var(--bd-border-strong);
    border-radius: 10px;
    font-size: 14px;
    outline: 0;
    font-family: inherit;
}

.bd-label-row input:focus {
    border-color: var(--bd-primary);
    box-shadow: 0 0 0 4px rgba(143, 26, 64, .14);
}

@media (max-width: 767px) {
    .bd-label-row {
        grid-template-columns: 1fr;
    }
}

.bd-noevent {
    text-align: center;
    padding: 50px 20px;
}

.bd-noevent i {
    font-size: 42px;
    color: #d9cbc2;
    display: block;
    margin-bottom: 12px;
}

.bd-noevent p {
    color: var(--bd-muted);
    margin-bottom: 18px;
}

.bd-modal .bd-form-actions {
    margin-top: 0;
}

.bd-modal .bd-group-flush {
    margin-top: 8px;
    padding-top: 18px;
}

/* ---- additions for the scholarship page ---- */
.bd-card-head {
    flex-wrap: wrap;
}

.bd-head-group {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-left: auto;
    align-items: center;
}

.bd-head-group form {
    margin: 0;
}

.bd-stats-4 {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

@media (max-width: 1100px) {
    .bd-stats-4 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 560px) {
    .bd-stats-4 {
        grid-template-columns: 1fr;
    }
}

.bd-stat strong small {
    font-size: 15px;
    font-weight: 600;
    color: var(--bd-muted);
}

.bd-grid-lang {
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
}

[data-lang-pane][hidden] {
    display: none !important;
}

.bd-tabpane {
    display: none;
}

.bd-tabpane.active {
    display: block;
    animation: bdFade .25s ease;
}

.bd-tabs-sec {
    margin-bottom: 22px;
}

.bd-tabs-sec .bd-tab i {
    font-size: 13px;
    color: var(--bd-muted);
}

.bd-tabs-sec .bd-tab.active i {
    color: var(--bd-primary);
}

.bd-tabs-sec .bd-badge {
    margin-left: 2px;
}

.bd-anchor {
    scroll-margin-top: 130px;
}

.bd-subhead {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}

.bd-subhead h3 {
    margin: 0;
    font-size: 17px;
    font-weight: 700;
    letter-spacing: -.01em;
}

.bd-title-form {
    background: #fffdfb;
    border: 1px solid var(--bd-border);
    border-radius: 14px;
    padding: 16px 18px;
    margin-bottom: 20px;
}

.bd-title-label {
    font-size: 12.5px;
    font-weight: 700;
    color: #4a3a3f;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.bd-title-label i {
    color: var(--bd-primary);
}

.bd-title-label span {
    color: var(--bd-muted);
    font-weight: 500;
}

.bd-title-actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 12px;
}

.bd-filter {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
    margin-bottom: 16px;
}

.bd-filter .bd-input-icon {
    flex: 1;
    min-width: 240px;
}

.bd-filter input[type=text],
.bd-filter select {
    width: 100%;
    height: 42px;
    padding: 0 14px;
    border: 1px solid var(--bd-border-strong);
    border-radius: 10px;
    background: #fff;
    font-size: 14px;
    color: var(--bd-text);
    outline: 0;
    font-family: inherit;
}

.bd-filter input[type=text] {
    padding-left: 40px;
}

.bd-filter select {
    width: auto;
    min-width: 160px;
    padding-right: 34px;
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748b' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 14px center;
}

.bd-filter input[type=text]:focus,
.bd-filter select:focus {
    border-color: var(--bd-primary);
    box-shadow: 0 0 0 4px rgba(143, 26, 64, .14);
}

.bd-lang-note {
    font-size: 12.5px;
    color: var(--bd-muted);
    margin: -4px 0 16px;
}

.bd-mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 12px;
    color: #4a3a3f;
}

.bd-wrap {
    white-space: normal;
    max-width: 520px;
    line-height: 1.5;
}

.bd-swatch {
    display: inline-block;
    width: 14px;
    height: 14px;
    border-radius: 4px;
    border: 1px solid rgba(0, 0, 0, .12);
    vertical-align: -2px;
    margin-right: 8px;
}

.bd-swatch.rt-theme-bg {
    background: #f3f4f6;
}

.bd-swatch.rt-primary-bg {
    background: #890c25;
}

.bd-cell-sm {
    font-size: 13.5px;
}

.bd-muted-note {
    color: var(--bd-muted);
    font-size: 13px;
    margin: 12px 0 0;
}

.bd-mt-sm {
    margin-top: 10px;
}

.bd-field-error {
    color: var(--bd-danger);
    font-size: 12.5px;
    margin-top: 8px;
}

/* Intro */
.bd-intro {
    display: grid;
    grid-template-columns: minmax(0, 340px) minmax(0, 1fr);
    gap: 26px;
    align-items: start;
}

.bd-intro-img img {
    width: 100%;
    aspect-ratio: 4 / 3;
    object-fit: cover;
    border-radius: 14px;
    display: block;
    border: 1px solid var(--bd-border);
    background: #f3e9e2;
}

.bd-eyebrow {
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .08em;
    text-transform: uppercase;
    color: var(--bd-primary);
    background: var(--bd-primary-soft);
    padding: 4px 10px;
    border-radius: 999px;
    margin-bottom: 12px;
}

.bd-intro-text h3 {
    font-size: 22px;
    font-weight: 700;
    letter-spacing: -.01em;
    margin: 0 0 10px;
    line-height: 1.3;
}

.bd-intro-text p {
    color: #4a3a3f;
    line-height: 1.75;
    margin: 0;
    white-space: pre-line;
}

@media (max-width: 860px) {
    .bd-intro {
        grid-template-columns: 1fr;
    }
}

.bd-intro-edit {
    display: grid;
    grid-template-columns: 200px 1fr;
    gap: 18px;
    align-items: center;
    margin-bottom: 22px;
}

.bd-pv-intro {
    aspect-ratio: 4 / 3;
    margin: 0;
}

@media (max-width: 560px) {
    .bd-intro-edit {
        grid-template-columns: 1fr;
    }
}

/* Website previews */
.bd-preview-box {
    margin-top: 24px;
    border: 1px dashed var(--bd-border-strong);
    border-radius: 14px;
    padding: 18px 20px;
    background: #fffdfb;
}

.bd-preview-bar {
    font-size: 12px;
    font-weight: 700;
    color: var(--bd-muted);
    text-transform: uppercase;
    letter-spacing: .06em;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.bd-preview-bar span {
    text-transform: none;
    letter-spacing: 0;
    font-weight: 500;
}

.bd-preview-title {
    font-size: 20px;
    font-weight: 700;
    margin: 0 0 14px;
    letter-spacing: -.01em;
}

.bd-preview-text {
    color: #4a3a3f;
    line-height: 1.7;
    margin: 0 0 12px;
    white-space: pre-line;
}

.bd-sch-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

@media (max-width: 860px) {
    .bd-sch-grid {
        grid-template-columns: 1fr;
    }
}

.sch-card {
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 10px 24px rgba(107, 15, 43, .08);
}

.sch-card.rt-theme-bg {
    background: #f3f4f6;
    color: #111827;
}

.sch-card.rt-primary-bg {
    background: #890c25;
    color: #fff;
}

.sch-title {
    font-size: 18px;
    font-weight: 700;
    margin: 0 0 10px;
}

.sch-amount {
    margin: 0 0 10px;
    font-weight: 600;
}

.sch-card u {
    font-weight: 700;
}

.sch-card p {
    margin: 6px 0 12px;
    opacity: .92;
}

.bd-bullets {
    list-style: none;
    margin: 0;
    padding: 0;
}

.bd-bullets li {
    position: relative;
    padding-left: 26px;
    margin: 9px 0;
    color: #1f2937;
}

.bd-bullets li:before {
    content: "";
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #890c25;
    position: absolute;
    left: 0;
    top: .5em;
}

.bd-acc {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.bd-acc-item {
    border: 1px solid var(--bd-border);
    border-radius: 12px;
    background: #fff;
    overflow: hidden;
}

.bd-acc-btn {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    border: 0;
    background: transparent;
    padding: 14px 18px;
    text-align: left;
    font-weight: 600;
    font-size: 14.5px;
    color: var(--bd-text);
    cursor: pointer;
    font-family: inherit;
}

.bd-acc-btn i {
    font-size: 12px;
    color: var(--bd-muted);
    transition: transform .2s;
}

.bd-acc-item.open .bd-acc-btn i {
    transform: rotate(180deg);
}

.bd-acc-item.open .bd-acc-btn {
    background: var(--bd-primary-soft);
    color: var(--bd-primary);
}

.bd-acc-body {
    display: none;
    padding: 14px 18px;
    border-top: 1px solid var(--bd-border);
}

.bd-acc-item.open .bd-acc-body {
    display: block;
}

.bd-acc-body p {
    margin: 0;
    color: #4a3a3f;
    line-height: 1.7;
    white-space: pre-line;
}

/* Requirements list editor */
.bd-li-editor {
    border: 1px solid var(--bd-border);
    border-radius: 14px;
    padding: 12px;
    background: #fffdfb;
}

.bd-li {
    display: flex;
    gap: 8px;
    align-items: center;
    margin-bottom: 10px;
}

.bd-li:last-child {
    margin-bottom: 0;
}

.bd-li-inputs {
    flex: 1;
    min-width: 0;
}

.bd-li-inputs input {
    width: 100%;
    height: 42px;
    padding: 0 14px;
    border: 1px solid var(--bd-border-strong);
    border-radius: 10px;
    background: #fff;
    font-size: 14px;
    outline: 0;
    font-family: inherit;
}

.bd-li-inputs input:focus {
    border-color: var(--bd-primary);
    box-shadow: 0 0 0 4px rgba(143, 26, 64, .14);
}

.bd-li .bd-icon-btn {
    flex: none;
}

/* Applications */
.bd-app-counts {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.bd-pill-st {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 13px;
    border-radius: 999px;
    font-weight: 700;
    font-size: 12.5px;
    white-space: nowrap;
}

.bd-pill-st.st-total {
    background: #f3e9e2;
    color: #2a1218;
}

.bd-pill-st.st-new {
    background: #e0f2fe;
    color: #0369a1;
}

.bd-pill-st.st-review {
    background: #fef3c7;
    color: #92400e;
}

.bd-pill-st.st-approved {
    background: #dcfce7;
    color: #166534;
}

.bd-pill-st.st-rejected {
    background: #fee2e2;
    color: #991b1b;
}

.bd-student {
    display: flex;
    align-items: center;
    gap: 12px;
}

.bd-initial {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--bd-primary-soft);
    color: var(--bd-primary);
    font-weight: 700;
    flex: none;
}

.bd-modal-row-3 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.bd-modal-row-4 {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

@media (max-width: 860px) {
    .bd-modal-row-3,
    .bd-modal-row-4 {
        grid-template-columns: 1fr 1fr;
    }
}

.bd-modal .bd-group {
    margin-top: 18px;
}

/* ---- additions for the admission page ---- */
.bd-grid-4 {
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

@media (max-width: 1000px) {
    .bd-grid-4 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 560px) {
    .bd-grid-4 {
        grid-template-columns: 1fr;
    }
}

.bd-title-row {
    display: flex;
    gap: 10px;
    align-items: flex-start;
}

.bd-title-row .bd-btn {
    flex: none;
    height: 42px;
}

.bd-grow {
    flex: 1;
    min-width: 0;
}

.bd-title-label .bd-langs {
    display: inline-flex;
    margin: 0 0 0 8px;
    vertical-align: middle;
}

.bd-title-form .bd-tabs-sm {
    margin: 0 0 12px;
}

@media (max-width: 640px) {
    .bd-title-row {
        flex-direction: column;
        align-items: stretch;
    }
}

.bd-intro-text .bd-tabs {
    margin: 0 0 14px;
}

.bd-intro-text h3 {
    white-space: normal;
}

.bd-meta-row {
    display: flex;
    gap: 18px;
    align-items: center;
    flex-wrap: wrap;
    margin-top: 6px;
    color: var(--bd-muted);
    font-size: 13px;
}

.bd-meta-row b {
    color: var(--bd-text);
}

.bd-meta-row .bd-langs {
    margin: 0;
}

.bd-preview-box .bd-tabs {
    margin-bottom: 14px;
}

.bd-table-wide {
    min-width: 1000px;
}

.bd-delname {
    font-weight: 700;
    margin-top: 10px;
    word-break: break-word;
}

.bd-delname:empty {
    display: none;
}

.bd-kv-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}

@media (max-width: 700px) {
    .bd-kv-grid {
        grid-template-columns: 1fr;
    }
}

.bd-kv {
    border: 1px solid var(--bd-border);
    border-radius: 12px;
    padding: 14px 16px;
    background: #fffdfb;
}

.bd-kv-label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .08em;
    text-transform: uppercase;
    color: var(--bd-muted);
    margin-bottom: 6px;
}

.bd-kv-value {
    font-size: 17px;
    font-weight: 700;
    line-height: 1.3;
}

.bd-kv-sub {
    color: #4a3a3f;
    font-size: 13.5px;
    line-height: 1.6;
    word-break: break-word;
}

.bd-kv-sub a {
    color: var(--bd-primary);
    font-weight: 600;
}

.bd-modal .bd-field + .bd-field {
    margin-top: 0;
}

.bd-modal .bd-mb > .bd-field {
    margin-bottom: 16px;
}

.bd-intro-edit {
    margin-top: 6px;
}

/* ===== Nexora theme: maroon + gold + cream, serif headings (same tokens as the curriculum pages) ===== */
:root {
    --bd-radius: 22px;
    --bd-shadow: 0 6px 18px -12px rgba(107, 15, 43, .18);
    --bd-gold: #c9a46a;
    --bd-serif: 'Cormorant Garamond', Georgia, serif;
    --bd-grad-hero: linear-gradient(120deg, #5e0b27 0%, #8f1a40 55%, #b3264f 100%);
    --bd-grad-accent: linear-gradient(135deg, #6b0f2b, #a31d49);
}

.main-panel .content-wrapper.bd-wrapper {
    background: #fff;
}

/* hero (page header) */
.bd-header {
    position: relative;
    overflow: hidden;
    align-items: center;
    border-radius: 26px;
    padding: 28px 30px;
    margin-bottom: 20px;
    color: #fff;
    background: repeating-linear-gradient(135deg, rgba(255, 255, 255, .045) 0 2px, transparent 2px 16px), var(--bd-grad-hero);
    box-shadow: 0 22px 44px -20px rgba(107, 15, 43, .6);
}

.bd-header::before,
.bd-header::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, .08);
    pointer-events: none;
}

.bd-header::before {
    width: 280px;
    height: 280px;
    right: -60px;
    top: -110px;
}

.bd-header::after {
    width: 180px;
    height: 180px;
    right: 150px;
    bottom: -110px;
}

.bd-header > * {
    position: relative;
    z-index: 1;
}

.bd-h1 {
    font-family: var(--bd-serif);
    font-size: 38px;
    font-weight: 700;
    letter-spacing: 0;
    line-height: 1.1;
    color: #fff;
    margin: 6px 0 8px;
}

.bd-sub {
    color: rgba(255, 255, 255, .84);
    max-width: 640px;
}

.bd-crumbs,
.bd-crumbs a {
    color: rgba(255, 255, 255, .78);
}

.bd-crumbs a:hover {
    color: #fff;
}

.bd-crumbs strong {
    color: #fff;
}

.bd-header .bd-btn-ghost {
    background: rgba(255, 255, 255, .14);
    border-color: rgba(255, 255, 255, .35);
    color: #fff;
}

.bd-header .bd-btn-ghost:hover {
    background: rgba(255, 255, 255, .24);
    color: #fff;
}

.bd-header .bd-btn-primary {
    background: #fff;
    color: #8f1a40;
    border-bottom-color: var(--bd-gold);
}

/* stats */
.bd-stat {
    border-radius: 18px;
    border-color: #eadfd8;
}

.bd-stat strong {
    font-family: var(--bd-serif);
    font-size: 28px;
    font-weight: 700;
    letter-spacing: 0;
    font-variant-numeric: lining-nums;
    font-feature-settings: "lnum" 1;
}

.bd-stat strong small {
    font-family: 'Inter', system-ui, sans-serif;
}

.bd-icon-blue,
.bd-icon-pink {
    background: #fbeaf0;
    color: #8f1a40;
}

.bd-icon-violet {
    background: #f3e8ee;
    color: #6b0f2b;
}

.bd-icon-green,
.bd-icon-amber {
    background: #fbf3e3;
    color: #a9812f;
}

.bd-stat .bd-icon-green {
    background: #fbeaf0;
    color: #8f1a40;
}

.bd-stat .bd-icon-pink {
    background: #f3e8ee;
    color: #6b0f2b;
}

.bd-stat .bd-icon-violet {
    background: #fbf3e3;
    color: #a9812f;
}

/* section navigation + tabs */
.bd-secnav {
    background: rgba(255, 255, 255, .94);
    border-color: #eadfd8;
    border-radius: 18px;
}

.bd-secnav a {
    border-radius: 12px;
}

.bd-secnav a span {
    background: #fbeaf0;
    color: #8f1a40;
}

.bd-secnav a:hover {
    background: #fbf3ee;
    color: #8f1a40;
}

.bd-secnav a.active {
    background: var(--bd-grad-accent);
    color: #fff;
    box-shadow: 0 10px 20px -10px rgba(107, 15, 43, .7);
}

.bd-secnav a.active span {
    background: rgba(255, 255, 255, .22);
    color: #fff;
}

.bd-tabs {
    border-radius: 14px;
}

.bd-tab {
    border-radius: 11px;
}

.bd-tab.active {
    background: var(--bd-grad-accent);
    color: #fff;
    box-shadow: 0 10px 20px -10px rgba(107, 15, 43, .7);
}

.bd-tab.active .bd-tab-code {
    background: rgba(255, 255, 255, .22);
    color: #fff;
}

.bd-tabs-sec .bd-tab.active i {
    color: #fff;
}

.bd-tabs-sm .bd-tab.active {
    background: #8f1a40;
    color: #fff;
    box-shadow: 0 4px 10px rgba(143, 26, 64, .3);
}

/* cards */
.bd-card {
    border-color: #eadfd8;
}

.bd-card-head h2 {
    font-family: var(--bd-serif);
    font-size: 23px;
    font-weight: 700;
    letter-spacing: 0;
}

.bd-card-head > .bd-icon:not(.bd-icon-red):not(.bd-icon-slate) {
    background: var(--bd-grad-accent);
    color: #fff;
    border-bottom: 3px solid var(--bd-gold);
    font-weight: 800;
    font-variant-numeric: lining-nums;
}

.bd-intro-text h3 {
    font-family: var(--bd-serif);
    font-size: 26px;
    font-weight: 700;
    letter-spacing: 0;
}

.bd-table-wrap {
    border-radius: 16px;
    border-color: #eadfd8;
}

/* buttons */
.bd-btn {
    border-radius: 12px;
}

.bd-btn-primary {
    background: var(--bd-grad-accent);
    border-bottom: 3px solid var(--bd-gold);
    box-shadow: 0 12px 22px -12px rgba(107, 15, 43, .7);
}

.bd-btn-primary:hover {
    background: var(--bd-grad-accent);
    filter: brightness(1.07);
    box-shadow: 0 14px 24px -12px rgba(107, 15, 43, .8);
}

.bd-icon-btn {
    border-radius: 10px;
}

/* modals */
.bd-dialog {
    border-radius: 26px;
    box-shadow: 0 30px 70px -20px rgba(0, 0, 0, .4);
}

.bd-mh h3 {
    font-family: var(--bd-serif);
    font-size: 23px;
    font-weight: 700;
    letter-spacing: 0;
}

.bd-mf {
    border-radius: 0 0 26px 26px;
}

@media (max-width: 767px) {
    .bd-header {
        padding: 22px 20px;
    }

    .bd-h1 {
        font-size: 28px;
    }
}

/* ===== Hero: blush-cream gradient + gold rings + dots (Scholarship Portal look) ===== */
.bd-header {
    color: var(--bd-text);
    border: 1px solid #f0dcd3;
    background: radial-gradient(circle at 100% 0, transparent 0 300px, rgba(201, 164, 106, .38) 301px 303px, transparent 304px 372px, rgba(201, 164, 106, .30) 373px 375px, transparent 376px), linear-gradient(120deg, #f6dde0 0%, #fbeeea 42%, #fdf5ef 70%, #f4e2c9 100%);
    box-shadow: 0 22px 44px -28px rgba(107, 15, 43, .35);
}

.bd-header::before {
    width: 230px;
    height: 230px;
    border-radius: 40px;
    right: -50px;
    bottom: -100px;
    top: auto;
    transform: rotate(32deg);
    background: linear-gradient(135deg, rgba(238, 200, 184, .6), rgba(238, 200, 184, .18));
}

.bd-header::after {
    width: 96px;
    height: 250px;
    right: 190px;
    top: 24px;
    bottom: auto;
    border-radius: 0;
    background: radial-gradient(circle, rgba(143, 26, 64, .2) 0 3px, transparent 3.6px) 0 0 / 48px 50px;
}

.bd-h1 {
    color: #2a1218;
}

.bd-sub {
    color: #6b5a60;
}

.bd-crumbs,
.bd-crumbs a {
    color: #8a7a7f;
}

.bd-crumbs a:hover {
    color: #8f1a40;
}

.bd-crumbs strong {
    color: #2a1218;
}

.bd-header .bd-btn-ghost {
    background: #fff;
    border-color: #eadfd8;
    color: #8f1a40;
}

.bd-header .bd-btn-ghost:hover {
    background: #fbeaf0;
    color: #6b0f2b;
}

@media (max-width: 767px) {
    .bd-header::after {
        display: none;
    }

    .bd-header::before {
        width: 170px;
        height: 170px;
        right: -60px;
        bottom: -80px;
    }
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
        <div class="content-wrapper bd-wrapper">
          <?php
          $waStatusClass = ['New' => 'st-new', 'Reviewed' => 'st-review', 'Accepted' => 'st-approved', 'Rejected' => 'st-rejected'];
          $waActiveReqs  = count(array_filter($waReqs, function ($r) { return $r['status'] === 'Active'; }));
          $waActiveDl    = count(array_filter($waDeadlines, function ($r) { return $r['status'] === 'Active'; }));
          $waMissingAll  = array_sum($waLabelMissing);
          $waGroupIcon   = ['Section titles' => 'fa-heading', 'Personal information' => 'fa-user', 'Academic information' => 'fa-graduation-cap',
                            'Financial information' => 'fa-coins', 'Agreement & submit' => 'fa-file-signature', 'Messages' => 'fa-message'];
          ?>

          <div class="bd-page">

              <!-- Toasts -->
              <div class="bd-toasts" aria-live="polite">
                  <?php if ($waFlash): ?>
                      <div class="bd-toast <?= $waFlash['type'] === 'success' ? 'bd-toast-success' : 'bd-toast-error' ?>" role="<?= $waFlash['type'] === 'success' ? 'status' : 'alert' ?>">
                          <i class="fa-solid <?= $waFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                          <span><?= wa_e($waFlash['text']) ?></span>
                          <button type="button" class="bd-toast-close" aria-label="Dismiss">&times;</button>
                      </div>
                  <?php endif; ?>
              </div>

              <!-- Page header -->
              <header class="bd-header">
                  <div>
                      <nav class="bd-crumbs" aria-label="Breadcrumb">
                          <a href="index.php"><i class="fa-solid fa-house"></i> Dashboard</a>
                          <i class="fa-solid fa-chevron-right"></i>
                          <strong>Admission</strong>
                      </nav>
                      <h1 class="bd-h1">Admission Page</h1>
                      <p class="bd-sub">First-year section, requirements, deadlines, notes, form texts and student applications, all in five languages.</p>
                  </div>
                  <div class="bd-header-actions">
                      <a class="bd-btn bd-btn-ghost" href="../admission.php" target="_blank" rel="noopener">
                          <i class="fa-solid fa-arrow-up-right-from-square"></i> View Page
                      </a>
                  </div>
              </header>

              <?php if ($waDbError): ?>
                  <div class="bd-inline-alert"><i class="fa-solid fa-database"></i> <?= wa_e($waDbError) ?></div>
              <?php else: ?>

              <!-- Stats -->
              <div class="bd-stats bd-stats-4">
                  <div class="bd-stat">
                      <span class="bd-icon bd-icon-green"><i class="fa-solid fa-list-check"></i></span>
                      <div><strong><?= (int)$waActiveReqs ?><small>/<?= count($waReqs) ?></small></strong><span>Active requirements</span></div>
                  </div>
                  <div class="bd-stat">
                      <span class="bd-icon bd-icon-amber"><i class="fa-solid fa-calendar-days"></i></span>
                      <div><strong><?= (int)$waActiveDl ?><small>/<?= count($waDeadlines) ?></small></strong><span>Active deadline rows</span></div>
                  </div>
                  <div class="bd-stat">
                      <span class="bd-icon bd-icon-pink"><i class="fa-solid fa-file-circle-check"></i></span>
                      <div><strong><?= count($waApps) ?></strong><span>Applications<?= (int)$waAppCounts['New'] ? ' &middot; ' . (int)$waAppCounts['New'] . ' new' : '' ?></span></div>
                  </div>
                  <div class="bd-stat">
                      <span class="bd-icon bd-icon-violet"><i class="fa-solid fa-language"></i></span>
                      <div><strong><?= (int)$waMissingAll ?></strong><span>Missing form-text translations</span></div>
                  </div>
              </div>

              <!-- Section navigation -->
              <nav class="bd-secnav" aria-label="Sections">
                  <a href="#sec-intro"><span>1</span> First-Year</a>
                  <a href="#sec-req"><span>2</span> Requirements</a>
                  <a href="#sec-deadlines"><span>3</span> Deadlines</a>
                  <a href="#sec-notes"><span>4</span> Notes</a>
                  <a href="#sec-labels"><span>5</span> Form Texts</a>
                  <a href="#sec-apps"><span>6</span> Applications</a>
              </nav>

              <!-- ================= 1. First-Year Applicants ================= -->
              <section class="bd-card bd-section" id="sec-intro">
                  <div class="bd-card-head">
                      <span class="bd-icon bd-icon-blue">1</span>
                      <div><h2>First-Year Applicants Section</h2><p>The title and picture at the top of admission.php.</p></div>
                      <div class="bd-head-group">
                          <button type="button" class="bd-btn bd-btn-primary bd-btn-sm" data-wa-open="afyModal"
                                  data-wa-fill="<?= wa_attr_json(wa_lang_cols('intro_title', wa_row_langs($wa, 'intro_title'))) ?>">
                              <i class="fa-solid fa-pen-to-square"></i> Edit Section
                          </button>
                          <form method="post" class="bd-inline" onsubmit="return confirm('Reset to the default title (5 languages) and image?');">
                              <?= wa_csrf_field() ?>
                              <input type="hidden" name="action" value="intro_reset">
                              <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset Default</button>
                          </form>
                      </div>
                  </div>

                  <div class="bd-intro wa-lang-scope">
                      <div class="bd-intro-img"><img src="<?= wa_e(wa_img_src($waIntroImage)) ?>" alt="Admission"></div>
                      <div class="bd-intro-text">
                          <span class="bd-eyebrow">Preview</span>
                          <?= wa_lang_tabs(true) ?>
                          <?php foreach ($WA_LANGS as $l => $lname): ?>
                              <h3 data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>><?= wa_e(wa_t($wa, 'intro_title', $l)) ?></h3>
                          <?php endforeach; ?>
                          <?= wa_chips($wa, ['intro_title']) ?>
                      </div>
                  </div>
              </section>

              <!-- ================= 2. Admission requirements ================= -->
              <section class="bd-card bd-section" id="sec-req">
                  <div class="bd-card-head">
                      <span class="bd-icon bd-icon-green">2</span>
                      <div><h2>Admission Requirements</h2><p><?= count($waReqs) ?> item<?= count($waReqs) === 1 ? '' : 's' ?> in the requirements list.</p></div>
                      <div class="bd-head-group">
                          <button type="button" class="bd-btn bd-btn-primary bd-btn-sm" data-wa-open="reqModal" data-wa-title="Add Requirement"
                                  data-wa-fill="<?= wa_attr_json(['sort_order' => $waNextReq, 'status' => 'Active', 'updated_view' => date('Y-m-d')]) ?>">
                              <i class="fa-solid fa-plus"></i> Add Requirement
                          </button>
                          <form method="post" class="bd-inline" onsubmit="return confirm('Replace all requirements with the default 10 items (5 languages)?');">
                              <?= wa_csrf_field() ?>
                              <input type="hidden" name="action" value="req_reset">
                              <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset to Default (10 Items)</button>
                          </form>
                      </div>
                  </div>

                  <form method="post" class="bd-title-form wa-lang-scope">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="req_title_save">
                      <div class="bd-title-label"><i class="fa-solid fa-heading"></i> Section title <span data-wa-lang-name></span> <?= wa_chips($wa, ['requirements_title']) ?></div>
                      <?= wa_lang_tabs(true) ?>
                      <div class="bd-title-row">
                          <div class="bd-field bd-grow"><?= wa_lang_input('requirements_title', wa_row_langs($wa, 'requirements_title'), '', 255, 'Admission Requirements & Deadlines') ?></div>
                          <button type="submit" class="bd-btn bd-btn-primary bd-btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save Title</button>
                      </div>
                  </form>

                  <div class="bd-filter">
                      <div class="bd-input-icon">
                          <i class="fa-solid fa-magnifying-glass"></i>
                          <input type="text" id="q" data-wa-filter="reqTable" placeholder="Search requirement text (any language)...">
                      </div>
                      <select id="filterStatus" data-wa-status="reqTable" aria-label="Status filter">
                          <option value="">All Status</option>
                          <option value="Active">Active</option>
                          <option value="Inactive">Inactive</option>
                      </select>
                      <button type="button" class="bd-btn bd-btn-ghost bd-btn-sm" id="btnReset" data-wa-clear="reqTable"><i class="fa-solid fa-rotate"></i> Reset</button>
                  </div>

                  <div class="bd-table-wrap">
                      <table class="bd-table" id="reqTable">
                          <thead>
                              <tr>
                                  <th style="width:48px">#</th>
                                  <th>Requirement</th>
                                  <th style="width:70px">Order</th>
                                  <th>Status</th>
                                  <th>Updated</th>
                                  <th class="bd-th-actions">Actions</th>
                              </tr>
                          </thead>
                          <tbody>
                              <?php if (!$waReqs): ?>
                                  <tr><td colspan="6" class="bd-empty">No requirement yet. Click <b>Add Requirement</b>.</td></tr>
                              <?php endif; ?>
                              <?php foreach ($waReqs as $i => $r):
                                  $search = [];
                                  foreach ($WA_LANGS as $l => $n) $search[] = $r['text_' . $l];
                                  $fill = ['id' => (int)$r['id'], 'sort_order' => (int)$r['sort_order'], 'status' => $r['status'], 'updated_view' => wa_date($r['updated_at'])]
                                      + wa_lang_cols('text', wa_row_langs($r, 'text'));
                              ?>
                                  <tr data-search="<?= wa_e(wa_lower(implode(' ', $search))) ?>" data-status="<?= wa_e($r['status']) ?>">
                                      <td><?= $i + 1 ?></td>
                                      <td><div class="bd-cell-title bd-wrap"><?= wa_e($r['text_en']) ?></div><?= wa_chips($r, ['text']) ?></td>
                                      <td><?= (int)$r['sort_order'] ?></td>
                                      <td><span class="bd-st <?= $r['status'] === 'Active' ? 'on' : 'off' ?>"><i class="fa-solid fa-power-off"></i> <?= wa_e($r['status']) ?></span></td>
                                      <td class="bd-nowrap"><?= wa_e(wa_date($r['updated_at'])) ?></td>
                                      <td class="bd-td-actions">
                                          <button type="button" class="bd-icon-btn" title="Edit" data-wa-open="reqModal" data-wa-title="Edit Requirement" data-wa-fill="<?= wa_attr_json($fill) ?>"><i class="fa-solid fa-pen"></i></button>
                                          <form method="post" class="bd-inline">
                                              <?= wa_csrf_field() ?>
                                              <input type="hidden" name="action" value="req_toggle">
                                              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                              <button type="submit" class="bd-icon-btn" title="Toggle Status"><i class="fa-solid fa-arrows-rotate"></i></button>
                                          </form>
                                          <button type="button" class="bd-icon-btn danger" title="Delete" data-wa-open="delModal"
                                                  data-wa-fill="<?= wa_attr_json(['action' => 'req_delete', 'id' => (int)$r['id'], 'del_title' => 'Delete Requirement', '__text' => $r['text_en']]) ?>"><i class="fa-solid fa-trash"></i></button>
                                      </td>
                                  </tr>
                              <?php endforeach; ?>
                              <tr class="wa-no-match" style="display:none"><td colspan="6" class="bd-empty">No data found.</td></tr>
                          </tbody>
                      </table>
                  </div>
              </section>

              <!-- ================= 3. Application deadlines ================= -->
              <section class="bd-card bd-section" id="sec-deadlines">
                  <div class="bd-card-head">
                      <span class="bd-icon bd-icon-amber">3</span>
                      <div><h2>Application Deadlines</h2><p>The table rows, plus the title and column headers above them.</p></div>
                      <div class="bd-head-group">
                          <button type="button" id="adlBtnAddRow" class="bd-btn bd-btn-primary bd-btn-sm" data-wa-open="adlModal" data-wa-title="Add Row"
                                  data-wa-fill="<?= wa_attr_json(['sort_order' => $waNextDl, 'status' => 'Active', 'updated_view' => date('Y-m-d')]) ?>">
                              <i class="fa-solid fa-plus"></i> Add Row
                          </button>
                          <form method="post" class="bd-inline" onsubmit="return confirm('Replace all rows with the default 4 rows (5 languages)?');">
                              <?= wa_csrf_field() ?>
                              <input type="hidden" name="action" value="dl_reset">
                              <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm" id="adlBtnResetDefault"><i class="fa-solid fa-rotate-left"></i> Reset to Default (4 Rows)</button>
                          </form>
                      </div>
                  </div>

                  <form method="post" class="bd-title-form wa-lang-scope">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="dl_head_save">
                      <div class="bd-title-label"><i class="fa-solid fa-heading"></i> Section title &amp; table headers <span data-wa-lang-name></span> <?= wa_chips($wa, ['deadlines_title', 'col_event', 'col_early', 'col_regular']) ?></div>
                      <?= wa_lang_tabs(true) ?>
                      <div class="bd-grid bd-grid-4">
                          <div class="bd-field"><label>Title</label><?= wa_lang_input('deadlines_title', wa_row_langs($wa, 'deadlines_title'), '', 255, 'Application Deadlines') ?></div>
                          <div class="bd-field"><label>Column 1</label><?= wa_lang_input('col_event', wa_row_langs($wa, 'col_event'), '', 190, 'Event') ?></div>
                          <div class="bd-field"><label>Column 2</label><?= wa_lang_input('col_early', wa_row_langs($wa, 'col_early'), '', 190, 'Restrictive Early Action') ?></div>
                          <div class="bd-field"><label>Column 3</label><?= wa_lang_input('col_regular', wa_row_langs($wa, 'col_regular'), '', 190, 'Regular Decision') ?></div>
                      </div>
                      <div class="bd-title-actions"><button type="submit" class="bd-btn bd-btn-ghost bd-btn-sm"><i class="fa-solid fa-floppy-disk"></i> Save Title &amp; Headers</button></div>
                  </form>

                  <div class="bd-filter">
                      <div class="bd-input-icon">
                          <i class="fa-solid fa-magnifying-glass"></i>
                          <input type="text" id="adlSearch" data-wa-filter="adlTable" placeholder="Search event / EA / RD...">
                      </div>
                      <select id="adlStatusFilter" data-wa-status="adlTable" aria-label="Status filter">
                          <option value="">All Status</option>
                          <option value="Active">Active</option>
                          <option value="Inactive">Inactive</option>
                      </select>
                      <button type="button" class="bd-btn bd-btn-ghost bd-btn-sm" id="adlBtnClearFilter" data-wa-clear="adlTable"><i class="fa-solid fa-rotate"></i> Reset</button>
                  </div>

                  <div class="bd-table-wrap">
                      <table class="bd-table" id="adlTable">
                          <thead>
                              <tr>
                                  <th style="width:48px">#</th>
                                  <th><?= wa_e(wa_t($wa, 'col_event', 'en')) ?></th>
                                  <th><?= wa_e(wa_t($wa, 'col_early', 'en')) ?></th>
                                  <th><?= wa_e(wa_t($wa, 'col_regular', 'en')) ?></th>
                                  <th style="width:70px">Order</th>
                                  <th>Status</th>
                                  <th>Updated</th>
                                  <th class="bd-th-actions">Actions</th>
                              </tr>
                          </thead>
                          <tbody id="adlTbody">
                              <?php if (!$waDeadlines): ?>
                                  <tr><td colspan="8" class="bd-empty">No row yet. Click <b>Add Row</b>.</td></tr>
                              <?php endif; ?>
                              <?php foreach ($waDeadlines as $i => $r):
                                  $search = [];
                                  foreach ($WA_LANGS as $l => $n) { $search[] = $r['event_' . $l]; $search[] = $r['early_' . $l]; $search[] = $r['regular_' . $l]; }
                                  $fill = ['id' => (int)$r['id'], 'sort_order' => (int)$r['sort_order'], 'status' => $r['status'], 'updated_view' => wa_date($r['updated_at'])]
                                      + wa_lang_cols('event', wa_row_langs($r, 'event')) + wa_lang_cols('early', wa_row_langs($r, 'early')) + wa_lang_cols('regular', wa_row_langs($r, 'regular'));
                              ?>
                                  <tr data-search="<?= wa_e(wa_lower(implode(' ', $search))) ?>" data-status="<?= wa_e($r['status']) ?>">
                                      <td><?= $i + 1 ?></td>
                                      <td><div class="bd-cell-title"><?= wa_e($r['event_en']) ?></div><?= wa_chips($r, ['event', 'early', 'regular']) ?></td>
                                      <td><?= wa_e($r['early_en']) ?></td>
                                      <td><?= wa_e($r['regular_en']) ?></td>
                                      <td><?= (int)$r['sort_order'] ?></td>
                                      <td><span class="bd-st <?= $r['status'] === 'Active' ? 'on' : 'off' ?>"><i class="fa-solid fa-power-off"></i> <?= wa_e($r['status']) ?></span></td>
                                      <td class="bd-nowrap"><?= wa_e(wa_date($r['updated_at'])) ?></td>
                                      <td class="bd-td-actions">
                                          <button type="button" class="bd-icon-btn" title="Edit" data-wa-open="adlModal" data-wa-title="Edit Row" data-wa-fill="<?= wa_attr_json($fill) ?>"><i class="fa-solid fa-pen"></i></button>
                                          <form method="post" class="bd-inline">
                                              <?= wa_csrf_field() ?>
                                              <input type="hidden" name="action" value="dl_toggle">
                                              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                              <button type="submit" class="bd-icon-btn" title="Toggle Status"><i class="fa-solid fa-arrows-rotate"></i></button>
                                          </form>
                                          <button type="button" class="bd-icon-btn danger" title="Delete" data-wa-open="delModal"
                                                  data-wa-fill="<?= wa_attr_json(['action' => 'dl_delete', 'id' => (int)$r['id'], 'del_title' => 'Delete Row', '__text' => $r['event_en']]) ?>"><i class="fa-solid fa-trash"></i></button>
                                      </td>
                                  </tr>
                              <?php endforeach; ?>
                              <tr class="wa-no-match" style="display:none"><td colspan="8" class="bd-empty">No data found.</td></tr>
                          </tbody>
                      </table>
                  </div>
              </section>

              <!-- ================= 4. Deadline notes ================= -->
              <section class="bd-card bd-section" id="sec-notes">
                  <div class="bd-card-head">
                      <span class="bd-icon bd-icon-violet">4</span>
                      <div><h2>Application Deadline Notes</h2><p>The two paragraphs shown under the deadlines table.</p></div>
                      <div class="bd-head-group">
                          <button type="button" class="bd-btn bd-btn-primary bd-btn-sm" data-wa-open="adlNoteModal"
                                  data-wa-fill="<?= wa_attr_json(wa_lang_cols('note1', wa_row_langs($wa, 'note1')) + wa_lang_cols('note2', wa_row_langs($wa, 'note2')) + ['notes_status' => $wa['notes_status'] ?? 'Active']) ?>">
                              <i class="fa-solid fa-pen-to-square"></i> Edit Notes
                          </button>
                          <form method="post" class="bd-inline" onsubmit="return confirm('Reset to the default notes (5 languages)?');">
                              <?= wa_csrf_field() ?>
                              <input type="hidden" name="action" value="notes_reset">
                              <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset to Default</button>
                          </form>
                      </div>
                  </div>

                  <div class="bd-preview-box wa-lang-scope">
                      <div class="bd-preview-bar"><i class="fa-solid fa-eye"></i> Website preview</div>
                      <?= wa_lang_tabs(true) ?>
                      <?php foreach ($WA_LANGS as $l => $lname): ?>
                          <div data-lang-pane="<?= $l ?>" <?= $l === 'en' ? '' : 'hidden' ?>>
                              <p class="bd-preview-text"><?= nl2br(wa_e(wa_t($wa, 'note1', $l)), false) ?></p>
                              <p class="bd-preview-text"><?= nl2br(wa_e(wa_t($wa, 'note2', $l)), false) ?></p>
                          </div>
                      <?php endforeach; ?>
                      <div class="bd-meta-row">
                          <span class="bd-st <?= ($wa['notes_status'] ?? 'Active') === 'Active' ? 'on' : 'off' ?>"><i class="fa-solid fa-power-off"></i> <?= wa_e($wa['notes_status'] ?? 'Active') ?></span>
                          <span>Updated: <b><?= wa_e(wa_date($wa['notes_updated_at'] ?? '')) ?></b></span>
                          <?= wa_chips($wa, ['note1', 'note2']) ?>
                      </div>
                  </div>
              </section>

              <!-- ================= 5. Application form texts ================= -->
              <section class="bd-card bd-section" id="sec-labels">
                  <div class="bd-card-head">
                      <span class="bd-icon bd-icon-blue">5</span>
                      <div><h2>Application Form Texts</h2><p>Labels, placeholders, options, button and messages of the form on admission.php.</p></div>
                      <div class="bd-head-group">
                          <form method="post" class="bd-inline" onsubmit="return confirm('Reset every form text to the default (5 languages)?');">
                              <?= wa_csrf_field() ?>
                              <input type="hidden" name="action" value="labels_reset">
                              <button type="submit" class="bd-btn bd-btn-danger-soft bd-btn-sm"><i class="fa-solid fa-rotate-left"></i> Reset to Default</button>
                          </form>
                      </div>
                  </div>

                  <form method="post" class="wa-lang-scope" id="waLabelsForm">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="labels_save">
                      <div class="bd-tabs" role="tablist" aria-label="Languages">
                          <?php foreach ($WA_LANGS as $code => $name): ?>
                              <button type="button" role="tab" class="bd-tab wa-lang-tab<?= $code === 'en' ? ' active' : '' ?>" data-lang="<?= $code ?>">
                                  <span class="bd-tab-code"><?= strtoupper($code) ?></span> <?= wa_e($name) ?>
                                  <?php if ($code === 'en'): ?><span class="bd-req">*</span>
                                  <?php elseif ($waLabelMissing[$code]): ?><span class="bd-badge bd-badge-warn"><?= (int)$waLabelMissing[$code] ?> missing</span>
                                  <?php else: ?><span class="bd-badge bd-badge-ok">&#10003;</span><?php endif; ?>
                              </button>
                          <?php endforeach; ?>
                      </div>
                      <?php
                      $groups = [];
                      foreach ($WA_LABELS as $key => $info) $groups[$info['group']][$key] = $info;
                      ?>
                      <?php foreach ($groups as $group => $items): ?>
                          <div class="bd-group">
                              <h3 class="bd-group-title"><i class="fa-solid <?= $waGroupIcon[$group] ?? 'fa-tag' ?>"></i> <?= wa_e($group) ?></h3>
                              <div class="bd-grid">
                                  <?php foreach ($items as $key => $info): ?>
                                      <div class="bd-field <?= $info['multi'] ? 'bd-span-2' : '' ?>">
                                          <label><?= wa_e($info['label']) ?></label>
                                          <?php foreach ($WA_LANGS as $l => $lname):
                                              $val = $waLabelValues[$key][$l] ?? '';
                                              $ph = $l === 'en' ? $info['default']['en'] : 'English: ' . str_replace("\n", ' / ', $waLabelValues[$key]['en'] ?? '');
                                          ?>
                                              <?php if ($info['multi']): ?>
                                                  <textarea rows="<?= $key === 'income_options' ? 3 : 2 ?>" name="lbl[<?= wa_e($key) ?>][<?= $l ?>]" data-lang-pane="<?= $l ?>" <?= $l === 'en' ? 'required' : 'hidden' ?> placeholder="<?= wa_e($ph) ?>"><?= wa_e($val) ?></textarea>
                                              <?php else: ?>
                                                  <input type="text" maxlength="500" name="lbl[<?= wa_e($key) ?>][<?= $l ?>]" data-lang-pane="<?= $l ?>" <?= $l === 'en' ? 'required' : 'hidden' ?> placeholder="<?= wa_e($ph) ?>" value="<?= wa_e($val) ?>">
                                              <?php endif; ?>
                                          <?php endforeach; ?>
                                      </div>
                                  <?php endforeach; ?>
                              </div>
                          </div>
                      <?php endforeach; ?>
                      <div class="bd-form-actions">
                          <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Form Texts</button>
                      </div>
                  </form>
              </section>

              <!-- ================= 6. Admission applications ================= -->
              <section class="bd-card bd-section" id="sec-apps">
                  <div class="bd-card-head">
                      <span class="bd-icon bd-icon-pink">6</span>
                      <div><h2>Admission Applications</h2><p>Sent from the form on admission.php.</p></div>
                      <div class="bd-head-group">
                          <a class="bd-btn bd-btn-ghost bd-btn-sm" href="<?= wa_e($WA_PAGE) ?>?export=csv"><i class="fa-solid fa-file-csv"></i> Export CSV</a>
                      </div>
                  </div>

                  <div class="bd-app-counts">
                      <span class="bd-pill-st st-total">Total: <?= count($waApps) ?></span>
                      <?php foreach ($waAppCounts as $s => $c): ?>
                          <span class="bd-pill-st <?= $waStatusClass[$s] ?? 'st-total' ?>"><?= wa_e($s) ?>: <?= (int)$c ?></span>
                      <?php endforeach; ?>
                  </div>

                  <div class="bd-filter">
                      <div class="bd-input-icon">
                          <i class="fa-solid fa-magnifying-glass"></i>
                          <input type="text" id="appxSearch" data-wa-filter="appxTable" placeholder="Search name / email / phone / country...">
                      </div>
                      <select id="appxStatusFilter" data-wa-status="appxTable" aria-label="Status filter">
                          <option value="">All Status</option>
                          <?php foreach ($WA_APP_STATUS as $s): ?><option value="<?= wa_e($s) ?>"><?= wa_e($s) ?></option><?php endforeach; ?>
                      </select>
                      <button type="button" class="bd-btn bd-btn-ghost bd-btn-sm" id="appxBtnClearFilter" data-wa-clear="appxTable"><i class="fa-solid fa-rotate"></i> Reset</button>
                  </div>

                  <div class="bd-table-wrap">
                      <table class="bd-table bd-table-wide" id="appxTable">
                          <thead>
                              <tr>
                                  <th style="width:48px">#</th>
                                  <th>Applicant</th>
                                  <th>Contact</th>
                                  <th>Academic</th>
                                  <th>Financial</th>
                                  <th>Status</th>
                                  <th>Applied</th>
                                  <th class="bd-th-actions">Actions</th>
                              </tr>
                          </thead>
                          <tbody>
                              <?php if (!$waApps): ?>
                                  <tr><td colspan="8" class="bd-empty">No application yet. Applications sent from admission.php appear here.</td></tr>
                              <?php endif; ?>
                              <?php foreach ($waApps as $i => $a):
                                  $name = trim($a['first_name'] . ' ' . $a['last_name']);
                                  $fill = [
                                      'id' => (int)$a['id'], 'status' => $a['status'], 'note' => (string)$a['note'],
                                      'v_name' => $name !== '' ? $name : '—', 'v_country' => $a['country'] ?: '—', 'v_email' => $a['email'] ?: '—', 'v_phone' => $a['phone'] ?: '—',
                                      'v_dob' => $a['dob'] ?: '—', 'v_gender' => $a['gender'] ?: '—', 'v_college' => $a['college'] ?: '—', 'v_gpa' => $a['gpa'] ?: '—',
                                      'v_current_college' => $a['current_college'] ?: '—', 'v_current_gpa' => $a['current_gpa'] ?: '—',
                                      'v_income' => $a['income'] ?: '—', 'v_aid' => $a['need_aid'] ?: '—',
                                      'v_applied' => $a['created_at'], 'v_updated' => $a['updated_at'], 'v_lang' => strtoupper((string)$a['lang']),
                                      'v_attach' => $a['attachment'] !== '' ? ($a['attachment_name'] !== '' ? $a['attachment_name'] : basename($a['attachment'])) : 'No file',
                                      'href_attach' => $a['attachment'] !== '' ? $WA_PAGE . '?download=' . (int)$a['id'] : '',
                                      'href_mail' => $a['email'] !== '' ? 'mailto:' . $a['email'] : '',
                                  ];
                                  $search = wa_lower(implode(' ', [$name, $a['email'], $a['phone'], $a['country'], $a['college'], $a['current_college']]));
                                  $initial = function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($name !== '' ? $name : '?', 0, 1));
                              ?>
                                  <tr data-search="<?= wa_e($search) ?>" data-status="<?= wa_e($a['status']) ?>">
                                      <td><?= $i + 1 ?></td>
                                      <td>
                                          <div class="bd-student">
                                              <span class="bd-initial"><?= wa_e($initial) ?></span>
                                              <div>
                                                  <div class="bd-cell-title"><?= wa_e($name !== '' ? $name : '—') ?></div>
                                                  <div class="bd-cell-sub"><?= wa_e($a['country'] ?: '—') ?></div>
                                              </div>
                                          </div>
                                      </td>
                                      <td>
                                          <div class="bd-cell-title bd-cell-sm"><?= wa_e($a['email'] ?: '—') ?></div>
                                          <div class="bd-cell-sub"><?= wa_e($a['phone'] ?: '—') ?></div>
                                      </td>
                                      <td>
                                          <div class="bd-cell-title bd-cell-sm"><?= wa_e($a['college'] ?: '—') ?></div>
                                          <div class="bd-cell-sub">GPA: <?= wa_e($a['gpa'] ?: '—') ?></div>
                                      </td>
                                      <td>
                                          <div class="bd-cell-title bd-cell-sm"><?= wa_e($a['income'] ?: '—') ?></div>
                                          <div class="bd-cell-sub">Aid: <?= wa_e($a['need_aid'] ?: '—') ?></div>
                                      </td>
                                      <td>
                                          <span class="bd-pill-st <?= $waStatusClass[$a['status']] ?? 'st-total' ?>"><?= wa_e($a['status']) ?></span>
                                          <?php if ($a['attachment'] !== ''): ?><div class="bd-cell-sub"><i class="fa-solid fa-paperclip"></i> file</div><?php endif; ?>
                                      </td>
                                      <td class="bd-nowrap"><?= wa_e(wa_date($a['created_at'])) ?></td>
                                      <td class="bd-td-actions">
                                          <button type="button" class="bd-icon-btn" title="View" data-wa-open="appxModal" data-wa-fill="<?= wa_attr_json($fill) ?>"><i class="fa-solid fa-eye"></i></button>
                                          <button type="button" class="bd-icon-btn danger" title="Delete" data-wa-open="delModal"
                                                  data-wa-fill="<?= wa_attr_json(['action' => 'app_delete', 'id' => (int)$a['id'], 'del_title' => 'Delete Application', '__text' => ($name !== '' ? $name : '—') . ' · ' . $a['email']]) ?>"><i class="fa-solid fa-trash"></i></button>
                                      </td>
                                  </tr>
                              <?php endforeach; ?>
                              <tr class="wa-no-match" style="display:none"><td colspan="8" class="bd-empty">No application matches the search.</td></tr>
                          </tbody>
                      </table>
                  </div>
              </section>

              <?php endif; ?>

          </div><!-- /.bd-page -->

          <?php if (!$waDbError): ?>

          <!-- ================= Modal: First-Year Applicants ================= -->
          <div class="bd-modal" id="afyModal" aria-hidden="true">
              <div class="bd-dialog md" role="dialog" aria-modal="true">
                  <form method="post" enctype="multipart/form-data" class="wa-lang-scope">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="intro_save">
                      <div class="bd-mh">
                          <h3><span class="bd-icon bd-icon-blue"><i class="fa-solid fa-image"></i></span> Edit First-Year Applicants Section</h3>
                          <button type="button" class="bd-x" data-wa-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
                      </div>
                      <div class="bd-mb">
                          <?= wa_lang_tabs() ?>
                          <div class="bd-field">
                              <label>Section title <span class="bd-req">*</span> <span class="bd-opt" data-wa-lang-name></span></label>
                              <?= wa_lang_input('intro_title', [], '', 255, 'First-Year Applicants') ?>
                          </div>

                          <div class="bd-intro-edit">
                              <div class="bd-pv bd-pv-intro">
                                  <img id="afyModalPreviewImage" src="<?= wa_e(wa_img_src($waIntroImage)) ?>"
                                       data-current="<?= wa_e(wa_img_src($waIntroImage)) ?>" data-default="<?= wa_e(wa_img_src($WA_DEFAULT_IMAGE)) ?>" alt="Preview">
                              </div>
                              <div>
                                  <label class="bd-btn bd-btn-ghost bd-btn-sm" for="afyInputImage" id="afyUploadBox"><i class="fa-solid fa-cloud-arrow-up"></i> Choose image</label>
                                  <input type="file" id="afyInputImage" name="intro_image_file" accept="image/jpeg,image/png,image/webp" hidden>
                                  <p class="bd-hint">PNG, JPG, WEBP &middot; max 5 MB &middot; same for every language. Leave empty to keep the existing image. Saved in uploads/admission-page/.</p>
                                  <label class="bd-check"><input type="checkbox" name="intro_use_default" value="1" id="afyUseDefault"> Use the default theme image</label>
                              </div>
                          </div>
                      </div>
                      <div class="bd-mf">
                          <button type="button" class="bd-btn bd-btn-ghost" data-wa-close>Cancel</button>
                          <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save Changes</button>
                      </div>
                  </form>
              </div>
          </div>

          <!-- ================= Modal: Add / Edit requirement ================= -->
          <div class="bd-modal" id="reqModal" aria-hidden="true">
              <div class="bd-dialog md" role="dialog" aria-modal="true">
                  <form method="post" class="wa-lang-scope">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="req_save">
                      <input type="hidden" name="id" value="">
                      <div class="bd-mh">
                          <h3><span class="bd-icon bd-icon-green"><i class="fa-solid fa-list-check"></i></span> <span data-wa-modal-title>Add Requirement</span></h3>
                          <button type="button" class="bd-x" data-wa-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
                      </div>
                      <div class="bd-mb">
                          <?= wa_lang_tabs() ?>
                          <div class="bd-field">
                              <label>Requirement text <span class="bd-req">*</span> <span class="bd-opt" data-wa-lang-name></span></label>
                              <?= wa_lang_textarea('text', [], '', 3, 'Write requirement...') ?>
                          </div>
                          <div class="bd-modal-row bd-modal-row-3">
                              <div class="bd-field"><label>Order <span class="bd-req">*</span></label><input type="number" name="sort_order" min="1" value="1" required></div>
                              <div class="bd-field"><label>Status <span class="bd-req">*</span></label>
                                  <select name="status"><option value="Active">Active</option><option value="Inactive">Inactive</option></select></div>
                              <div class="bd-field"><label>Updated</label><input type="text" name="updated_view" value="—" readonly></div>
                          </div>
                      </div>
                      <div class="bd-mf">
                          <button type="button" class="bd-btn bd-btn-ghost" data-wa-close>Cancel</button>
                          <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                      </div>
                  </form>
              </div>
          </div>

          <!-- ================= Modal: Add / Edit deadline row ================= -->
          <div class="bd-modal" id="adlModal" aria-hidden="true">
              <div class="bd-dialog md" role="dialog" aria-modal="true">
                  <form method="post" class="wa-lang-scope">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="dl_save">
                      <input type="hidden" name="id" value="">
                      <div class="bd-mh">
                          <h3><span class="bd-icon bd-icon-amber"><i class="fa-solid fa-calendar-days"></i></span> <span data-wa-modal-title>Add Row</span></h3>
                          <button type="button" class="bd-x" data-wa-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
                      </div>
                      <div class="bd-mb">
                          <?= wa_lang_tabs() ?>
                          <div class="bd-field">
                              <label>Event <span class="bd-req">*</span> <span class="bd-opt" data-wa-lang-name></span></label>
                              <?= wa_lang_input('event', [], '', 255, 'e.g., Standard Application Deadline') ?>
                          </div>
                          <div class="bd-grid">
                              <div class="bd-field"><label>Restrictive Early Action <span class="bd-req">*</span></label><?= wa_lang_input('early', [], '', 190, 'e.g., November 1') ?></div>
                              <div class="bd-field"><label>Regular Decision <span class="bd-req">*</span></label><?= wa_lang_input('regular', [], '', 190, 'e.g., January 10') ?></div>
                          </div>
                          <div class="bd-modal-row bd-modal-row-3">
                              <div class="bd-field"><label>Order <span class="bd-req">*</span></label><input type="number" name="sort_order" required min="1" value="1"></div>
                              <div class="bd-field"><label>Status <span class="bd-req">*</span></label>
                                  <select name="status"><option value="Active">Active</option><option value="Inactive">Inactive</option></select></div>
                              <div class="bd-field"><label>Updated</label><input type="text" name="updated_view" value="—" readonly></div>
                          </div>
                      </div>
                      <div class="bd-mf">
                          <button type="button" class="bd-btn bd-btn-ghost" data-wa-close>Cancel</button>
                          <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                      </div>
                  </form>
              </div>
          </div>

          <!-- ================= Modal: Deadline notes ================= -->
          <div class="bd-modal" id="adlNoteModal" aria-hidden="true">
              <div class="bd-dialog md" role="dialog" aria-modal="true">
                  <form method="post" class="wa-lang-scope">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="notes_save">
                      <div class="bd-mh">
                          <h3><span class="bd-icon bd-icon-violet"><i class="fa-solid fa-note-sticky"></i></span> Edit Deadline Notes</h3>
                          <button type="button" class="bd-x" data-wa-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
                      </div>
                      <div class="bd-mb">
                          <?= wa_lang_tabs() ?>
                          <div class="bd-field">
                              <label>Paragraph 1 <span class="bd-req">*</span> <span class="bd-opt" data-wa-lang-name></span></label>
                              <?= wa_lang_textarea('note1', [], '', 3, 'Write first paragraph...') ?>
                          </div>
                          <div class="bd-field">
                              <label>Paragraph 2 <span class="bd-req">*</span> <span class="bd-opt" data-wa-lang-name></span></label>
                              <?= wa_lang_textarea('note2', [], '', 4, 'Write second paragraph...') ?>
                          </div>
                          <div class="bd-modal-row bd-modal-row-2">
                              <div class="bd-field"><label>Status</label>
                                  <select name="notes_status"><option value="Active">Active (shown)</option><option value="Inactive">Inactive (hidden)</option></select></div>
                              <div class="bd-field"><label>Updated</label><input type="text" value="<?= wa_e(wa_date($wa['notes_updated_at'] ?? '')) ?>" readonly></div>
                          </div>
                      </div>
                      <div class="bd-mf">
                          <button type="button" class="bd-btn bd-btn-ghost" data-wa-close>Cancel</button>
                          <button type="submit" class="bd-btn bd-btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                      </div>
                  </form>
              </div>
          </div>

          <!-- ================= Modal: Application details ================= -->
          <div class="bd-modal" id="appxModal" aria-hidden="true">
              <div class="bd-dialog" role="dialog" aria-modal="true">
                  <form method="post">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="app_save">
                      <input type="hidden" name="id" value="">
                      <div class="bd-mh">
                          <h3><span class="bd-icon bd-icon-pink"><i class="fa-solid fa-file-circle-check"></i></span> Application Details</h3>
                          <button type="button" class="bd-x" data-wa-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
                      </div>
                      <div class="bd-mb">
                          <div class="bd-kv-grid">
                              <div class="bd-kv">
                                  <span class="bd-kv-label">Applicant</span>
                                  <div class="bd-kv-value" data-wa-text="v_name">—</div>
                                  <div class="bd-kv-sub" data-wa-text="v_country">—</div>
                              </div>
                              <div class="bd-kv">
                                  <span class="bd-kv-label">Contact</span>
                                  <div class="bd-kv-sub">Email: <a data-wa-text="v_email" data-wa-href="href_mail">—</a></div>
                                  <div class="bd-kv-sub">Phone: <span data-wa-text="v_phone">—</span></div>
                              </div>
                              <div class="bd-kv">
                                  <span class="bd-kv-label">Personal</span>
                                  <div class="bd-kv-sub">DOB: <span data-wa-text="v_dob">—</span></div>
                                  <div class="bd-kv-sub">Gender: <span data-wa-text="v_gender">—</span></div>
                              </div>
                              <div class="bd-kv">
                                  <span class="bd-kv-label">Academic</span>
                                  <div class="bd-kv-sub">College: <span data-wa-text="v_college">—</span> &middot; GPA: <span data-wa-text="v_gpa">—</span></div>
                                  <div class="bd-kv-sub">Current: <span data-wa-text="v_current_college">—</span> &middot; GPA: <span data-wa-text="v_current_gpa">—</span></div>
                              </div>
                              <div class="bd-kv">
                                  <span class="bd-kv-label">Financial</span>
                                  <div class="bd-kv-sub">Household income: <span data-wa-text="v_income">—</span></div>
                                  <div class="bd-kv-sub">Need aid: <span data-wa-text="v_aid">—</span></div>
                              </div>
                              <div class="bd-kv">
                                  <span class="bd-kv-label">Submitted</span>
                                  <div class="bd-kv-sub">Applied: <span data-wa-text="v_applied">—</span></div>
                                  <div class="bd-kv-sub">Updated: <span data-wa-text="v_updated">—</span> &middot; Language: <span data-wa-text="v_lang">—</span></div>
                              </div>
                          </div>

                          <div class="bd-group bd-group-flush">
                              <h3 class="bd-group-title">Review</h3>
                              <div class="bd-grid">
                                  <div class="bd-field">
                                      <label>Status</label>
                                      <select name="status">
                                          <?php foreach ($WA_APP_STATUS as $s): ?><option value="<?= wa_e($s) ?>"><?= wa_e($s) ?></option><?php endforeach; ?>
                                      </select>
                                  </div>
                                  <div class="bd-field">
                                      <label>Attachment</label>
                                      <a class="bd-btn bd-btn-ghost bd-btn-sm" data-wa-href="href_attach" target="_blank" rel="noopener"><i class="fa-solid fa-paperclip"></i> <span data-wa-text="v_attach">Open file</span></a>
                                      <div class="bd-help" data-wa-show-empty="href_attach">No file uploaded</div>
                                  </div>
                                  <div class="bd-field bd-span-2">
                                      <label>Admin note <span class="bd-opt">(only visible here)</span></label>
                                      <textarea name="note" rows="3" maxlength="5000" placeholder="Write a note for the admissions team..."></textarea>
                                  </div>
                              </div>
                          </div>
                      </div>
                      <div class="bd-mf">
                          <button class="bd-btn bd-btn-ghost" type="button" data-wa-close>Cancel</button>
                          <button class="bd-btn bd-btn-danger-soft" type="submit" name="do_delete" value="1" formnovalidate onclick="return confirm('Delete this application and its file?');"><i class="fa-solid fa-trash"></i> Delete</button>
                          <button class="bd-btn bd-btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Update Status</button>
                      </div>
                  </form>
              </div>
          </div>

          <!-- ================= Modal: Confirm delete (shared) ================= -->
          <div class="bd-modal" id="delModal" aria-hidden="true">
              <div class="bd-dialog sm" role="dialog" aria-modal="true">
                  <form method="post">
                      <?= wa_csrf_field() ?>
                      <input type="hidden" name="action" value="">
                      <input type="hidden" name="id" value="">
                      <div class="bd-mh"><h3><span class="bd-icon bd-icon-red"><i class="fa-solid fa-trash"></i></span> <span data-wa-text="del_title">Delete</span></h3></div>
                      <div class="bd-mb">
                          <p class="bd-modal-text">Are you sure you want to delete this? It cannot be undone.</p>
                          <p class="bd-modal-text bd-delname" data-wa-text-main></p>
                      </div>
                      <div class="bd-mf">
                          <button type="button" class="bd-btn bd-btn-ghost" data-wa-close>Cancel</button>
                          <button type="submit" class="bd-btn bd-btn-danger"><i class="fa-solid fa-trash"></i> Delete</button>
                      </div>
                  </form>
              </div>
          </div>

          <?php endif; ?>

        </div><!-- /.content-wrapper -->
      </div><!-- /.main-panel -->
    </div><!-- /.page-body-wrapper -->
  </div><!-- /.container-scroller -->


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
  /* Admission admin UI: language tabs, modals, filters, image preview */
  (function () {
    "use strict";
    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
    var LANG_NAMES = { en: "English", bn: "বাংলা", fr: "Français", es: "Español", ru: "Русский" };

    /* ---------- Language tabs ---------- */
    function setLang(scope, lang) {
      if (!scope) return;
      scope.dataset.lang = lang;
      $$(".wa-lang-tab", scope).forEach(function (t) {
        if (t.closest(".wa-lang-scope") === scope) {
          var on = t.dataset.lang === lang;
          t.classList.toggle("active", on);
          t.setAttribute("aria-selected", on ? "true" : "false");
        }
      });
      $$("[data-lang-pane]", scope).forEach(function (p) { if (p.closest(".wa-lang-scope") === scope) p.hidden = p.dataset.langPane !== lang; });
      $$("[data-wa-lang-name]", scope).forEach(function (n) { n.textContent = "(" + (LANG_NAMES[lang] || lang) + ")"; });
    }
    document.addEventListener("click", function (e) {
      var tab = e.target.closest(".wa-lang-tab");
      if (tab) setLang(tab.closest(".wa-lang-scope"), tab.dataset.lang);
    });
    // A required English field on a hidden tab: show that tab so the browser can point at it.
    document.addEventListener("invalid", function (e) {
      var pane = e.target.closest ? e.target.closest("[data-lang-pane]") : null;
      if (pane && pane.hidden) setLang(pane.closest(".wa-lang-scope"), pane.dataset.langPane);
    }, true);
    $$(".wa-lang-scope").forEach(function (s) { setLang(s, "en"); });

    /* ---------- Modals ---------- */
    function openModal(id, opener) {
      var m = document.getElementById(id);
      if (!m) return;
      var fill = null;
      if (opener && opener.dataset.waFill) { try { fill = JSON.parse(opener.dataset.waFill); } catch (err) { fill = null; } }

      var form = $("form", m);
      if (form) {
        form.reset();
        $$('input[type="hidden"]', form).forEach(function (h) { if (h.name !== "csrf") h.value = h.defaultValue; });
      }
      var title = $("[data-wa-modal-title]", m);
      if (title) {
        if (!title.dataset.default) title.dataset.default = title.textContent;
        title.textContent = (opener && opener.dataset.waTitle) || title.dataset.default;
      }
      var main = $("[data-wa-text-main]", m);
      if (main) main.textContent = "";

      var data = fill || {};
      Object.keys(data).forEach(function (k) {
        if (k === "__text") { if (main) main.textContent = data[k]; return; }
        $$('[name="' + k + '"]', m).forEach(function (el) { if (el.type !== "file") el.value = data[k] === null ? "" : data[k]; });
      });
      $$("[data-wa-text]", m).forEach(function (el) {
        if (!el.dataset.default) el.dataset.default = el.textContent;
        var v = data[el.dataset.waText];
        el.textContent = (v === undefined || v === null || v === "") ? el.dataset.default : v;
      });
      $$("[data-wa-href]", m).forEach(function (el) {
        var v = data[el.dataset.waHref] || "";
        if (v) el.setAttribute("href", v); else el.removeAttribute("href");
        el.hidden = !v && el.tagName === "A" && el.classList.contains("bd-btn");
      });
      $$("[data-wa-show-empty]", m).forEach(function (el) { el.hidden = !!data[el.dataset.waShowEmpty]; });
      $$(".wa-lang-scope", m).forEach(function (s) { setLang(s, "en"); });
      if (m.id === "afyModal") resetAfyPreview();

      m.classList.add("open");
      m.setAttribute("aria-hidden", "false");
      document.body.style.overflow = "hidden";
      var first = $("input:not([type=hidden]):not([readonly]):not([hidden]):not([type=file]), textarea:not([hidden]), select", m);
      if (first) setTimeout(function () { first.focus(); }, 60);
    }
    function closeModal(m) {
      if (!m) return;
      m.classList.remove("open");
      m.setAttribute("aria-hidden", "true");
      if (!$(".bd-modal.open")) document.body.style.overflow = "";
    }
    document.addEventListener("click", function (e) {
      var opener = e.target.closest("[data-wa-open]");
      if (opener) { e.preventDefault(); openModal(opener.dataset.waOpen, opener); return; }
      var closer = e.target.closest("[data-wa-close]");
      if (closer) { closeModal(closer.closest(".bd-modal")); return; }
      if (e.target.classList && e.target.classList.contains("bd-modal")) closeModal(e.target);
    });
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") $$(".bd-modal.open").forEach(closeModal);
    });

    /* ---------- Search / status filters ---------- */
    function applyFilter(tableId) {
      var table = document.getElementById(tableId);
      if (!table) return;
      var qEl = $('[data-wa-filter="' + tableId + '"]');
      var sEl = $('[data-wa-status="' + tableId + '"]');
      var q = qEl ? qEl.value.trim().toLowerCase() : "";
      var st = sEl ? sEl.value : "";
      var rows = $$("tbody tr[data-search]", table);
      var shown = 0;
      rows.forEach(function (r) {
        var ok = (!q || r.dataset.search.indexOf(q) !== -1) && (!st || r.dataset.status === st);
        r.style.display = ok ? "" : "none";
        if (ok) shown++;
      });
      var none = $("tbody tr.wa-no-match", table);
      if (none) none.style.display = (rows.length && !shown) ? "" : "none";
    }
    $$("[data-wa-filter]").forEach(function (el) { el.addEventListener("input", function () { applyFilter(el.dataset.waFilter); }); });
    $$("[data-wa-status]").forEach(function (el) { el.addEventListener("change", function () { applyFilter(el.dataset.waStatus); }); });
    $$("[data-wa-clear]").forEach(function (el) {
      el.addEventListener("click", function () {
        var id = el.dataset.waClear;
        var q = $('[data-wa-filter="' + id + '"]'), s = $('[data-wa-status="' + id + '"]');
        if (q) q.value = "";
        if (s) s.value = "";
        applyFilter(id);
      });
    });

    /* ---------- First-Year image: file picker + preview ---------- */
    var file = document.getElementById("afyInputImage");
    var img = document.getElementById("afyModalPreviewImage");
    var useDefault = document.getElementById("afyUseDefault");
    function resetAfyPreview() { if (img) img.src = img.dataset.current; }
    if (file && img) {
      file.addEventListener("change", function () {
        var f = this.files && this.files[0];
        if (!f) { resetAfyPreview(); return; }
        if (["image/jpeg", "image/png", "image/webp"].indexOf(f.type) === -1 || f.size > 5 * 1024 * 1024) {
          alert("Please choose a JPG, PNG or WEBP image up to 5 MB.");
          this.value = "";
          return;
        }
        if (useDefault) useDefault.checked = false;
        img.src = URL.createObjectURL(f);
      });
    }
    if (useDefault) useDefault.addEventListener("change", function () {
      if (this.checked) { if (file) file.value = ""; img.src = img.dataset.default; }
      else resetAfyPreview();
    });

    /* ---------- Toasts ---------- */
    $$(".bd-toast").forEach(function (t) {
      function close() { t.classList.add("leaving"); setTimeout(function () { t.remove(); }, 300); }
      t.querySelector(".bd-toast-close").addEventListener("click", close);
      if (t.classList.contains("bd-toast-success")) setTimeout(close, 4500);
    });

    /* ---------- Section nav highlights the section in view ---------- */
    var links = $$(".bd-secnav a");
    if (links.length && "IntersectionObserver" in window) {
      var map = {};
      links.forEach(function (a) { map[a.getAttribute("href").slice(1)] = a; });
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (en.isIntersecting) {
            links.forEach(function (a) { a.classList.remove("active"); });
            if (map[en.target.id]) map[en.target.id].classList.add("active");
          }
        });
      }, { rootMargin: "-35% 0px -55% 0px" });
      Object.keys(map).forEach(function (id) { var el = document.getElementById(id); if (el) io.observe(el); });
    }
  })();
</script>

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

  </body>

</html>
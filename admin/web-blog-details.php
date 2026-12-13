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


$BDP_PAGE = 'web-blog-details.php';
/* Article images */
$BDP_UPLOAD_DIR = dirname(__DIR__) . '/uploads/blogs/';
$BDP_UPLOAD_WEB = 'uploads/blogs/';
$BDP_CRUMB_DIR = dirname(__DIR__) . '/uploads/breadcrumb-banner/';
$BDP_CRUMB_WEB = 'uploads/breadcrumb-banner/';
$BDP_LEGACY_WEB = ['uploads/blog-details/'];

/* Article parts in page order */
$BDP_FIELDS = [
    'detail_title' => ['line', 'Article title', 'If left blank, the blog card title will be displayed.'],
    'crumb_title' => ['line', 'Breadcrumb big title', 'If left blank, the default title of the Breadcrumb section will be displayed.'],
    'intro' => ['text', 'Intro text', ''],
    'heading1' => ['line', 'Section 1: heading', ''],
    'para1' => ['text', 'Section 1: text', ''],
    'heading2' => ['line', 'Section 2: heading', ''],
    'para2' => ['text', 'Section 2: text', ''],
    'quote_title' => ['line', 'Quote box: title', ''],
    'quote_text' => ['text', 'Quote box: text', ''],
    'quote_author' => ['line', 'Quote box: name', ''],
    'after_quote' => ['text', 'Text after the quote', ''],
    'sub_title' => ['line', 'Sub section: title', ''],
    'sub_text' => ['text', 'Sub section: text', ''],
    'checks' => ['text', 'Check list (one item per line)', 'প্রতিটা লাইন = একটা ✓ item'],
    'end_text' => ['text', 'Ending text', ''],
];
$BDP_IMAGES = ['featured_image', 'image_1', 'image_2', 'image_3'];
/* Page texts: key => [group, admin label, max length] */
$BDP_LABEL_META = [
    'crumb_home' => ['crumb', 'First link (Home)', 100],
    'crumb_parent' => ['crumb', 'Second item (Blogs)', 100],
    'crumb_title' => ['crumb', 'Big title (used when an article has no breadcrumb title)', 255],
    'share_label' => ['share', 'Label', 100],
    'form_title' => ['form', 'Form title', 255],
    'ph_name' => ['form', 'Name box placeholder', 150],
    'ph_email' => ['form', 'Email box placeholder', 150],
    'ph_subject' => ['form', 'Subject box placeholder', 150],
    'ph_message' => ['form', 'Message box placeholder', 150],
    'btn_submit' => ['form', 'Button text', 100],
    'msg_success' => ['form', 'Message: sent', 255],
    'msg_required' => ['form', 'Message: empty fields', 255],
    'msg_email' => ['form', 'Message: wrong email', 255],
    'msg_failed' => ['form', 'Message: could not save', 255],
    'nf_title' => ['notfound', 'Title', 255],
    'nf_text' => ['notfound', 'Text', 500],
    'nf_button' => ['notfound', 'Button text (opens blog.php)', 100],
];

/* Default content (same as blog_details.sql). Used by Reset Default. */
$BDP_DEFAULT_LABELS = [
    'crumb_home' => ['en' => 'Home', 'bn' => 'হোম', 'fr' => 'Accueil', 'es' => 'Inicio', 'ru' => 'Главная'],
    'crumb_parent' => ['en' => 'Blogs', 'bn' => 'ব্লগ', 'fr' => 'Blogs', 'es' => 'Blogs', 'ru' => 'Блоги'],
    'crumb_title' => ['en' => 'University Blog', 'bn' => 'বিশ্ববিদ্যালয় ব্লগ', 'fr' => 'Blog de l\'université', 'es' => 'Blog de la universidad', 'ru' => 'Блог университета'],
    'share_label' => ['en' => 'Share:', 'bn' => 'শেয়ার করুন:', 'fr' => 'Partager :', 'es' => 'Compartir:', 'ru' => 'Поделиться:'],
    'form_title' => ['en' => 'Share your opinion here!', 'bn' => 'এখানে আপনার মতামত দিন!', 'fr' => 'Partagez votre avis ici !', 'es' => '¡Comparte tu opinión aquí!', 'ru' => 'Поделитесь своим мнением!'],
    'ph_name' => ['en' => 'Enter your name', 'bn' => 'আপনার নাম লিখুন', 'fr' => 'Entrez votre nom', 'es' => 'Introduce tu nombre', 'ru' => 'Введите ваше имя'],
    'ph_email' => ['en' => 'Enter your email', 'bn' => 'আপনার ইমেইল লিখুন', 'fr' => 'Entrez votre e-mail', 'es' => 'Introduce tu correo electrónico', 'ru' => 'Введите ваш e-mail'],
    'ph_subject' => ['en' => 'Enter your Subject', 'bn' => 'বিষয় লিখুন', 'fr' => 'Entrez le sujet', 'es' => 'Introduce el asunto', 'ru' => 'Введите тему'],
    'ph_message' => ['en' => 'Enter Your Message', 'bn' => 'আপনার বার্তা লিখুন', 'fr' => 'Entrez votre message', 'es' => 'Escribe tu mensaje', 'ru' => 'Введите ваше сообщение'],
    'btn_submit' => ['en' => 'Submit Review', 'bn' => 'মতামত পাঠান', 'fr' => 'Envoyer l\'avis', 'es' => 'Enviar opinión', 'ru' => 'Отправить отзыв'],
    'msg_success' => ['en' => 'Review submitted successfully.', 'bn' => 'আপনার মতামত সফলভাবে পাঠানো হয়েছে।', 'fr' => 'Votre avis a bien été envoyé.', 'es' => 'Tu opinión se ha enviado correctamente.', 'ru' => 'Ваш отзыв успешно отправлен.'],
    'msg_required' => ['en' => 'Please fill in all fields.', 'bn' => 'অনুগ্রহ করে সবগুলো ঘর পূরণ করুন।', 'fr' => 'Veuillez remplir tous les champs.', 'es' => 'Por favor, completa todos los campos.', 'ru' => 'Пожалуйста, заполните все поля.'],
    'msg_email' => ['en' => 'Please enter a valid email address.', 'bn' => 'অনুগ্রহ করে একটি সঠিক ইমেইল ঠিকানা দিন।', 'fr' => 'Veuillez saisir une adresse e-mail valide.', 'es' => 'Introduce una dirección de correo válida.', 'ru' => 'Пожалуйста, введите корректный адрес e-mail.'],
    'msg_failed' => ['en' => 'Sorry, your review could not be submitted. Please try again.', 'bn' => 'দুঃখিত, আপনার মতামত পাঠানো যায়নি। আবার চেষ্টা করুন।', 'fr' => 'Désolé, votre avis n\'a pas pu être envoyé. Veuillez réessayer.', 'es' => 'Lo sentimos, no se pudo enviar tu opinión. Inténtalo de nuevo.', 'ru' => 'Извините, не удалось отправить отзыв. Попробуйте ещё раз.'],
    'nf_title' => ['en' => 'Article not found', 'bn' => 'লেখাটি পাওয়া যায়নি', 'fr' => 'Article introuvable', 'es' => 'Artículo no encontrado', 'ru' => 'Статья не найдена'],
    'nf_text' => ['en' => 'The article you are looking for is not available. It may have been removed or hidden.', 'bn' => 'আপনি যে লেখাটি খুঁজছেন সেটি এখন পাওয়া যাচ্ছে না। হয়তো এটি সরিয়ে ফেলা বা লুকিয়ে রাখা হয়েছে।', 'fr' => 'L\'article que vous recherchez n\'est pas disponible. Il a peut-être été supprimé ou masqué.', 'es' => 'El artículo que buscas no está disponible. Puede que se haya eliminado u ocultado.', 'ru' => 'Статья, которую вы ищете, недоступна. Возможно, она была удалена или скрыта.'],
    'nf_button' => ['en' => 'Back to Blog', 'bn' => 'ব্লগে ফিরে যান', 'fr' => 'Retour au blog', 'es' => 'Volver al blog', 'ru' => 'Вернуться в блог'],
];
$BDP_DEFAULT_SETTINGS = ['crumb_image' => 'assets/images/banner/breadcrumb.jpg', 'share_facebook' => 'https://www.facebook.com/sharer/sharer.php?u={url}', 'share_instagram' => '', 'share_linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url={url}', 'share_twitter' => 'https://twitter.com/intent/tweet?url={url}&text={title}', 'share_behance' => '', 'share_status' => 'Active', 'form_status' => 'Active'];
$BDP_DEFAULT_ARTICLES = [
    ['match' => 'Classroom community-building It\'s ok to try something new feature!', 'images' => ['featured_image' => 'assets/images/blog/blog-details.jpg', 'image_1' => 'assets/images/blog/blog-recent-1.jpg', 'image_2' => 'assets/images/blog/blog-recent-2.jpg', 'image_3' => 'assets/images/blog/blog-recent-3.jpg'], 'fields' => [
        'detail_title' => ['en' => 'Classroom Community-Building: It’s OK to Try Something New!', 'bn' => 'ক্লাসরুমে কমিউনিটি গড়ে তোলা: নতুন কিছু চেষ্টা করাই যায়!', 'fr' => 'Créer une communauté en classe : on peut essayer quelque chose de nouveau !', 'es' => 'Construir comunidad en el aula: ¡está bien probar algo nuevo!', 'ru' => 'Сплочение класса: пробовать что-то новое — это нормально!'],
        'crumb_title' => ['en' => 'Classroom Community-Building', 'bn' => 'ক্লাসরুম কমিউনিটি গঠন', 'fr' => 'Communauté en classe', 'es' => 'Comunidad en el aula', 'ru' => 'Сплочение класса'],
        'intro' => ['en' => 'Creating a positive classroom environment is an essential part of effective learning. By encouraging communication, collaboration, and creativity, students can develop confidence and build meaningful connections with their peers.', 'bn' => 'একটি ইতিবাচক ক্লাসরুম পরিবেশ তৈরি করা কার্যকর শিক্ষার একটি অপরিহার্য অংশ। যোগাযোগ, সহযোগিতা ও সৃজনশীলতাকে উৎসাহিত করলে শিক্ষার্থীরা আত্মবিশ্বাস অর্জন করে এবং সহপাঠীদের সঙ্গে অর্থবহ সম্পর্ক গড়ে তোলে।', 'fr' => 'Créer un environnement de classe positif est essentiel à un apprentissage efficace. En encourageant la communication, la collaboration et la créativité, les étudiants gagnent en confiance et tissent des liens solides avec leurs camarades.', 'es' => 'Crear un ambiente positivo en el aula es esencial para un aprendizaje eficaz. Al fomentar la comunicación, la colaboración y la creatividad, los estudiantes ganan confianza y establecen vínculos significativos con sus compañeros.', 'ru' => 'Позитивная атмосфера в классе — важная часть эффективного обучения. Когда поощряются общение, сотрудничество и творчество, студенты обретают уверенность и выстраивают крепкие связи с однокурсниками.'],
        'heading1' => ['en' => 'Create a Supportive Learning Environment', 'bn' => 'সহায়ক শিক্ষার পরিবেশ তৈরি করুন', 'fr' => 'Créer un environnement d\'apprentissage bienveillant', 'es' => 'Crear un entorno de aprendizaje de apoyo', 'ru' => 'Создайте поддерживающую учебную среду'],
        'para1' => ['en' => 'A welcoming classroom atmosphere encourages students to participate actively and share their ideas. Teachers can introduce new activities, group discussions, and creative methods to make learning more engaging.', 'bn' => 'আন্তরিক একটি ক্লাসরুম পরিবেশ শিক্ষার্থীদের সক্রিয়ভাবে অংশ নিতে ও নিজেদের ভাবনা প্রকাশ করতে উৎসাহিত করে। শিক্ষকেরা নতুন কার্যক্রম, দলগত আলোচনা ও সৃজনশীল পদ্ধতি যোগ করে শেখাকে আরও আকর্ষণীয় করে তুলতে পারেন।', 'fr' => 'Une atmosphère accueillante encourage les étudiants à participer activement et à partager leurs idées. Les enseignants peuvent proposer de nouvelles activités, des discussions de groupe et des méthodes créatives pour rendre l\'apprentissage plus stimulant.', 'es' => 'Un ambiente acogedor anima a los estudiantes a participar activamente y a compartir sus ideas. Los docentes pueden introducir nuevas actividades, debates en grupo y métodos creativos para que el aprendizaje sea más atractivo.', 'ru' => 'Доброжелательная атмосфера побуждает студентов активно участвовать в занятиях и делиться идеями. Преподаватели могут предлагать новые задания, групповые обсуждения и творческие методы, чтобы сделать обучение интереснее.'],
        'heading2' => ['en' => 'Encourage Collaboration and Creativity', 'bn' => 'সহযোগিতা ও সৃজনশীলতাকে উৎসাহ দিন', 'fr' => 'Encourager la collaboration et la créativité', 'es' => 'Fomentar la colaboración y la creatividad', 'ru' => 'Поощряйте сотрудничество и творчество'],
        'para2' => ['en' => 'Students learn better when they work together and explore new ideas. Collaborative activities help develop teamwork, problem-solving skills, and confidence.', 'bn' => 'শিক্ষার্থীরা একসঙ্গে কাজ করলে এবং নতুন ধারণা খুঁজে দেখলে আরও ভালোভাবে শেখে। দলগত কার্যক্রম একসঙ্গে কাজ করার মানসিকতা, সমস্যা সমাধানের দক্ষতা ও আত্মবিশ্বাস বাড়াতে সাহায্য করে।', 'fr' => 'Les étudiants apprennent mieux lorsqu\'ils travaillent ensemble et explorent de nouvelles idées. Les activités collaboratives développent l\'esprit d\'équipe, la résolution de problèmes et la confiance en soi.', 'es' => 'Los estudiantes aprenden mejor cuando trabajan juntos y exploran nuevas ideas. Las actividades colaborativas ayudan a desarrollar el trabajo en equipo, la resolución de problemas y la confianza.', 'ru' => 'Студенты учатся лучше, когда работают вместе и исследуют новые идеи. Совместная работа развивает командные навыки, умение решать задачи и уверенность в себе.'],
        'quote_title' => ['en' => 'The Unipix Advantage', 'bn' => 'Unipix এর বিশেষত্ব', 'fr' => 'L\'avantage Unipix', 'es' => 'La ventaja Unipix', 'ru' => 'Преимущество Unipix'],
        'quote_text' => ['en' => 'At Unipix, we believe that innovative learning approaches help students discover their potential. Our educational environment encourages curiosity, creativity, and lifelong learning.', 'bn' => 'Unipix এ আমরা বিশ্বাস করি, উদ্ভাবনী শিক্ষাপদ্ধতি শিক্ষার্থীদের নিজেদের সম্ভাবনা আবিষ্কারে সাহায্য করে। আমাদের শিক্ষার পরিবেশ কৌতূহল, সৃজনশীলতা ও আজীবন শেখার আগ্রহকে উৎসাহিত করে।', 'fr' => 'Chez Unipix, nous pensons que des approches pédagogiques innovantes aident les étudiants à révéler leur potentiel. Notre environnement éducatif encourage la curiosité, la créativité et l\'apprentissage tout au long de la vie.', 'es' => 'En Unipix creemos que los enfoques de aprendizaje innovadores ayudan a los estudiantes a descubrir su potencial. Nuestro entorno educativo fomenta la curiosidad, la creatividad y el aprendizaje permanente.', 'ru' => 'В Unipix мы уверены, что инновационные подходы к обучению помогают студентам раскрыть свой потенциал. Наша образовательная среда поощряет любознательность, творчество и обучение на протяжении всей жизни.'],
        'quote_author' => ['en' => 'Maria Sarapoba', 'bn' => 'মারিয়া সারাপোবা', 'fr' => 'Maria Sarapoba', 'es' => 'Maria Sarapoba', 'ru' => 'Мария Сарапоба'],
        'after_quote' => ['en' => 'Whether you\'re looking to advance your career, pursue your passions, or simply expand your horizons, Unipix is here to help you unlock your full potential.', 'bn' => 'আপনি ক্যারিয়ারে এগিয়ে যেতে চান, নিজের পছন্দের কাজে মন দিতে চান, কিংবা শুধু জ্ঞানের দিগন্ত বাড়াতে চান, আপনার পূর্ণ সম্ভাবনা বিকাশে Unipix সবসময় পাশে আছে।', 'fr' => 'Que vous souhaitiez faire progresser votre carrière, suivre vos passions ou simplement élargir vos horizons, Unipix est là pour vous aider à révéler tout votre potentiel.', 'es' => 'Ya sea que quieras impulsar tu carrera, seguir tus pasiones o simplemente ampliar tus horizontes, Unipix está aquí para ayudarte a desarrollar todo tu potencial.', 'ru' => 'Хотите ли вы продвинуться в карьере, заниматься любимым делом или просто расширить кругозор — Unipix поможет вам полностью раскрыть свой потенциал.'],
        'sub_title' => ['en' => 'Why Lifelong Learning Matters:', 'bn' => 'আজীবন শিক্ষা কেন গুরুত্বপূর্ণ:', 'fr' => 'Pourquoi apprendre tout au long de la vie :', 'es' => 'Por qué importa el aprendizaje permanente:', 'ru' => 'Почему важно учиться всю жизнь:'],
        'sub_text' => ['en' => 'Lifelong learning helps individuals adapt to changes, improve their skills, and explore new opportunities. Continuous education creates personal growth and professional success.', 'bn' => 'আজীবন শিক্ষা মানুষকে পরিবর্তনের সঙ্গে মানিয়ে নিতে, দক্ষতা বাড়াতে এবং নতুন সুযোগ খুঁজে নিতে সাহায্য করে। নিরবচ্ছিন্ন শিক্ষা ব্যক্তিগত বিকাশ ও পেশাগত সাফল্য এনে দেয়।', 'fr' => 'Apprendre tout au long de la vie aide chacun à s\'adapter aux changements, à améliorer ses compétences et à saisir de nouvelles opportunités. La formation continue favorise l\'épanouissement personnel et la réussite professionnelle.', 'es' => 'El aprendizaje permanente ayuda a las personas a adaptarse a los cambios, mejorar sus habilidades y descubrir nuevas oportunidades. La formación continua impulsa el crecimiento personal y el éxito profesional.', 'ru' => 'Обучение на протяжении всей жизни помогает адаптироваться к переменам, совершенствовать навыки и открывать новые возможности. Непрерывное образование ведёт к личностному росту и профессиональному успеху.'],
        'checks' => ['en' => implode("\n", ['Encourage interactive classroom activities', 'Support creativity through new learning methods', 'Build communication and teamwork skills', 'Create opportunities for personal development', 'Promote continuous learning experiences']), 'bn' => implode("\n", ['ক্লাসরুমে ইন্টারঅ্যাকটিভ কার্যক্রমে উৎসাহ দিন', 'নতুন শিক্ষাপদ্ধতির মাধ্যমে সৃজনশীলতাকে সহায়তা করুন', 'যোগাযোগ ও দলগত কাজের দক্ষতা গড়ে তুলুন', 'ব্যক্তিগত উন্নয়নের সুযোগ তৈরি করুন', 'নিরবচ্ছিন্ন শেখার অভিজ্ঞতাকে উৎসাহিত করুন']), 'fr' => implode("\n", ['Encourager les activités interactives en classe', 'Soutenir la créativité grâce à de nouvelles méthodes', 'Développer la communication et le travail d\'équipe', 'Créer des occasions de développement personnel', 'Favoriser l\'apprentissage continu']), 'es' => implode("\n", ['Fomentar actividades interactivas en el aula', 'Apoyar la creatividad con nuevos métodos de aprendizaje', 'Desarrollar la comunicación y el trabajo en equipo', 'Crear oportunidades de desarrollo personal', 'Promover experiencias de aprendizaje continuo']), 'ru' => implode("\n", ['Поощряйте интерактивные занятия в классе', 'Поддерживайте творчество новыми методами обучения', 'Развивайте навыки общения и командной работы', 'Создавайте возможности для личностного роста', 'Поддерживайте непрерывное обучение'])],
        'end_text' => ['en' => 'At Unipix, we believe education has the power to change lives, inspire innovation, and create positive impact in the world.', 'bn' => 'Unipix এ আমরা বিশ্বাস করি, শিক্ষা মানুষের জীবন বদলে দিতে, উদ্ভাবনে অনুপ্রেরণা জোগাতে এবং বিশ্বে ইতিবাচক পরিবর্তন আনতে পারে।', 'fr' => 'Chez Unipix, nous croyons que l\'éducation peut changer des vies, inspirer l\'innovation et avoir un impact positif sur le monde.', 'es' => 'En Unipix creemos que la educación tiene el poder de cambiar vidas, inspirar la innovación y generar un impacto positivo en el mundo.', 'ru' => 'В Unipix мы верим, что образование способно менять жизни, вдохновлять на инновации и делать мир лучше.'],
    ]],
    ['match' => 'Those inequalities are inequalities that occur within households', 'images' => ['featured_image' => '', 'image_1' => 'assets/images/blog/blog-recent-2.jpg', 'image_2' => 'assets/images/blog/blog-recent-1.jpg', 'image_3' => 'assets/images/blog/blog-recent-3.jpg'], 'fields' => [
        'detail_title' => ['en' => 'Inequalities That Begin Within Households', 'bn' => 'যে বৈষম্য শুরু হয় পরিবারের ভেতর থেকেই', 'fr' => 'Les inégalités qui naissent au sein des ménages', 'es' => 'Las desigualdades que nacen dentro de los hogares', 'ru' => 'Неравенство, которое начинается дома'],
        'crumb_title' => ['en' => 'Inequality at Home', 'bn' => 'পরিবারের ভেতরের বৈষম্য', 'fr' => 'Inégalités au foyer', 'es' => 'Desigualdad en el hogar', 'ru' => 'Неравенство в семье'],
        'intro' => ['en' => 'Inequality is usually discussed at the level of countries and communities, but some of the most lasting gaps begin at home. How time, money, and opportunities are shared inside a household shapes who studies, who works, and whose voice is heard.', 'bn' => 'বৈষম্য নিয়ে সাধারণত দেশ বা সমাজের পর্যায়ে আলোচনা হয়, কিন্তু সবচেয়ে দীর্ঘস্থায়ী কিছু ব্যবধান শুরু হয় ঘর থেকেই। পরিবারের ভেতরে সময়, অর্থ ও সুযোগ কীভাবে ভাগ হয়, তা ঠিক করে দেয় কে পড়াশোনা করবে, কে কাজ করবে এবং কার কথা শোনা হবে।', 'fr' => 'On parle généralement des inégalités à l\'échelle des pays ou des communautés, mais certains des écarts les plus durables naissent à la maison. La façon dont le temps, l\'argent et les opportunités sont partagés dans un foyer détermine qui étudie, qui travaille et qui est écouté.', 'es' => 'Solemos hablar de desigualdad a nivel de países y comunidades, pero algunas de las brechas más duraderas empiezan en casa. La forma en que se reparten el tiempo, el dinero y las oportunidades dentro de un hogar determina quién estudia, quién trabaja y a quién se escucha.', 'ru' => 'О неравенстве обычно говорят на уровне стран и сообществ, но самые устойчивые разрывы часто возникают дома. То, как в семье распределяются время, деньги и возможности, определяет, кто учится, кто работает и чьё мнение учитывается.'],
        'heading1' => ['en' => 'Unequal Access to Time and Resources', 'bn' => 'সময় ও সম্পদে অসম সুযোগ', 'fr' => 'Un accès inégal au temps et aux ressources', 'es' => 'Acceso desigual al tiempo y a los recursos', 'ru' => 'Неравный доступ ко времени и ресурсам'],
        'para1' => ['en' => 'In many families, older siblings look after younger ones, daughters take on more housework, and a single laptop is shared by everyone. These small daily differences add up, leaving some students with far less time and space to learn.', 'bn' => 'অনেক পরিবারে বড় ভাইবোনেরা ছোটদের দেখাশোনা করে, মেয়েরা বেশি ঘরের কাজ করে, আর একটি ল্যাপটপ সবাই মিলে ব্যবহার করে। প্রতিদিনের এই ছোট ছোট পার্থক্য জমে জমে কিছু শিক্ষার্থীর পড়াশোনার সময় ও জায়গা অনেক কমিয়ে দেয়।', 'fr' => 'Dans de nombreuses familles, les aînés s\'occupent des plus jeunes, les filles assument davantage de tâches ménagères et un seul ordinateur est partagé par tous. Ces petites différences quotidiennes s\'accumulent et laissent à certains étudiants bien moins de temps et d\'espace pour apprendre.', 'es' => 'En muchas familias, los hermanos mayores cuidan de los pequeños, las hijas asumen más tareas domésticas y un solo portátil se comparte entre todos. Estas pequeñas diferencias diarias se acumulan y dejan a algunos estudiantes con mucho menos tiempo y espacio para aprender.', 'ru' => 'Во многих семьях старшие дети присматривают за младшими, дочери выполняют больше домашней работы, а один ноутбук делят все. Эти мелкие ежедневные различия накапливаются, и у некоторых студентов остаётся гораздо меньше времени и места для учёбы.'],
        'heading2' => ['en' => 'How Inequality Shapes Learning', 'bn' => 'বৈষম্য কীভাবে শেখাকে প্রভাবিত করে', 'fr' => 'Comment les inégalités influencent l\'apprentissage', 'es' => 'Cómo la desigualdad influye en el aprendizaje', 'ru' => 'Как неравенство влияет на обучение'],
        'para2' => ['en' => 'Students without a quiet place to study, reliable internet, or help with homework often fall behind through no fault of their own. Recognising these hidden barriers is the first step towards removing them.', 'bn' => 'যাদের পড়ার জন্য নিরিবিলি জায়গা, নির্ভরযোগ্য ইন্টারনেট বা বাড়ির কাজে সাহায্য নেই, তারা নিজের কোনো দোষ ছাড়াই প্রায়ই পিছিয়ে পড়ে। এই লুকানো বাধাগুলো চিনতে পারাই সেগুলো দূর করার প্রথম ধাপ।', 'fr' => 'Les étudiants qui n\'ont ni coin calme pour travailler, ni connexion internet fiable, ni aide pour leurs devoirs prennent souvent du retard sans en être responsables. Reconnaître ces obstacles invisibles est la première étape pour les lever.', 'es' => 'Los estudiantes sin un lugar tranquilo para estudiar, sin internet fiable o sin ayuda con los deberes suelen quedarse atrás sin tener la culpa. Reconocer estas barreras ocultas es el primer paso para eliminarlas.', 'ru' => 'Студенты, у которых нет тихого места для занятий, надёжного интернета или помощи с домашними заданиями, часто отстают не по своей вине. Признать эти скрытые барьеры — первый шаг к их устранению.'],
        'quote_title' => ['en' => 'Research That Starts at Home', 'bn' => 'ঘর থেকে শুরু হওয়া গবেষণা', 'fr' => 'Une recherche qui commence à la maison', 'es' => 'Una investigación que empieza en casa', 'ru' => 'Исследования, которые начинаются дома'],
        'quote_text' => ['en' => 'Our researchers study how decisions made around the kitchen table affect education, health, and income. Understanding the household helps us design fairer policies for the whole community.', 'bn' => 'আমাদের গবেষকেরা দেখেন, পরিবারের ভেতরে নেওয়া সিদ্ধান্তগুলো কীভাবে শিক্ষা, স্বাস্থ্য ও আয়ের ওপর প্রভাব ফেলে। পরিবারকে বোঝা আমাদের পুরো সমাজের জন্য আরও ন্যায্য নীতি তৈরি করতে সাহায্য করে।', 'fr' => 'Nos chercheurs étudient comment les décisions prises autour de la table familiale influencent l\'éducation, la santé et les revenus. Comprendre le foyer nous aide à concevoir des politiques plus justes pour toute la communauté.', 'es' => 'Nuestros investigadores estudian cómo las decisiones tomadas en torno a la mesa familiar influyen en la educación, la salud y los ingresos. Comprender el hogar nos ayuda a diseñar políticas más justas para toda la comunidad.', 'ru' => 'Наши исследователи изучают, как решения, принятые за семейным столом, влияют на образование, здоровье и доходы. Понимание семьи помогает разрабатывать более справедливую политику для всего общества.'],
        'quote_author' => ['en' => 'Dr. Elena Brooks', 'bn' => 'ড. এলেনা ব্রুকস', 'fr' => 'Dr Elena Brooks', 'es' => 'Dra. Elena Brooks', 'ru' => 'Д-р Елена Брукс'],
        'after_quote' => ['en' => 'By listening to families and students, Unipix turns everyday experiences into evidence that can guide schools, local governments, and support programmes.', 'bn' => 'পরিবার ও শিক্ষার্থীদের কথা শুনে Unipix প্রতিদিনের অভিজ্ঞতাকে এমন তথ্যে রূপ দেয়, যা স্কুল, স্থানীয় সরকার ও সহায়তা কর্মসূচিকে পথ দেখাতে পারে।', 'fr' => 'En écoutant les familles et les étudiants, Unipix transforme les expériences du quotidien en données capables d\'orienter les écoles, les collectivités locales et les programmes d\'aide.', 'es' => 'Escuchando a las familias y a los estudiantes, Unipix convierte las experiencias cotidianas en evidencias que pueden orientar a escuelas, gobiernos locales y programas de apoyo.', 'ru' => 'Прислушиваясь к семьям и студентам, Unipix превращает повседневный опыт в данные, которые помогают школам, местным властям и программам поддержки.'],
        'sub_title' => ['en' => 'What Can Help Close the Gap?', 'bn' => 'ব্যবধান কমাতে কী সাহায্য করতে পারে?', 'fr' => 'Comment réduire l\'écart ?', 'es' => '¿Qué puede ayudar a cerrar la brecha?', 'ru' => 'Что поможет сократить разрыв?'],
        'sub_text' => ['en' => 'Small changes inside and outside the home can make a big difference for every member of the family.', 'bn' => 'ঘরের ভেতরে ও বাইরে ছোট ছোট পরিবর্তন পরিবারের প্রত্যেক সদস্যের জীবনে বড় পার্থক্য আনতে পারে।', 'fr' => 'De petits changements, à la maison comme à l\'extérieur, peuvent faire une grande différence pour chaque membre de la famille.', 'es' => 'Pequeños cambios dentro y fuera de casa pueden marcar una gran diferencia para cada miembro de la familia.', 'ru' => 'Небольшие изменения дома и за его пределами могут многое изменить для каждого члена семьи.'],
        'checks' => ['en' => implode("\n", ['Share household tasks fairly among all family members', 'Create a quiet, dedicated space for study', 'Provide equal access to devices and the internet', 'Support scholarships for students from low-income homes', 'Encourage open conversations about goals and needs']), 'bn' => implode("\n", ['পরিবারের সবার মধ্যে ঘরের কাজ ন্যায্যভাবে ভাগ করুন', 'পড়াশোনার জন্য একটি নিরিবিলি নির্দিষ্ট জায়গা তৈরি করুন', 'ডিভাইস ও ইন্টারনেটে সবার সমান সুযোগ নিশ্চিত করুন', 'নিম্ন আয়ের পরিবারের শিক্ষার্থীদের বৃত্তিতে সহায়তা করুন', 'লক্ষ্য ও প্রয়োজন নিয়ে খোলামেলা আলোচনায় উৎসাহ দিন']), 'fr' => implode("\n", ['Répartir équitablement les tâches ménagères entre tous', 'Aménager un espace calme dédié aux études', 'Garantir un accès égal aux appareils et à internet', 'Soutenir les bourses pour les étudiants de foyers modestes', 'Encourager le dialogue sur les objectifs et les besoins']), 'es' => implode("\n", ['Repartir las tareas del hogar de forma justa entre todos', 'Crear un espacio tranquilo dedicado al estudio', 'Garantizar el mismo acceso a dispositivos e internet', 'Apoyar becas para estudiantes de hogares con bajos ingresos', 'Fomentar conversaciones abiertas sobre metas y necesidades']), 'ru' => implode("\n", ['Справедливо распределяйте домашние обязанности', 'Выделите тихое место для учёбы', 'Обеспечьте равный доступ к устройствам и интернету', 'Поддерживайте стипендии для студентов из малообеспеченных семей', 'Открыто обсуждайте цели и потребности'])],
        'end_text' => ['en' => 'At Unipix, we believe that fairness at home is the foundation of opportunity in the classroom and beyond.', 'bn' => 'Unipix এ আমরা বিশ্বাস করি, ঘরের ভেতরের ন্যায্যতাই ক্লাসরুমে এবং তার বাইরেও সুযোগের ভিত্তি।', 'fr' => 'Chez Unipix, nous pensons que l\'équité à la maison est le fondement des chances de réussite, en classe comme ailleurs.', 'es' => 'En Unipix creemos que la equidad en el hogar es la base de las oportunidades, en el aula y fuera de ella.', 'ru' => 'В Unipix мы верим, что справедливость дома — основа возможностей в учёбе и за её пределами.'],
    ]],
    ['match' => 'After decades of improvement, cardiovascular health rates', 'images' => ['featured_image' => '', 'image_1' => 'assets/images/blog/blog-recent-1.jpg', 'image_2' => 'assets/images/blog/blog-recent-2.jpg', 'image_3' => 'assets/images/blog/blog-recent-3.jpg'], 'fields' => [
        'detail_title' => ['en' => 'After Decades of Improvement, Cardiovascular Health Needs Attention Again', 'bn' => 'কয়েক দশকের উন্নতির পর হৃদ্‌স্বাস্থ্যে আবার মনোযোগ দেওয়ার সময়', 'fr' => 'Après des décennies de progrès, la santé cardiovasculaire mérite à nouveau notre attention', 'es' => 'Tras décadas de mejora, la salud cardiovascular vuelve a necesitar atención', 'ru' => 'После десятилетий улучшений здоровье сердца снова требует внимания'],
        'crumb_title' => ['en' => 'Cardiovascular Health', 'bn' => 'হৃদ্‌স্বাস্থ্য', 'fr' => 'Santé cardiovasculaire', 'es' => 'Salud cardiovascular', 'ru' => 'Здоровье сердца'],
        'intro' => ['en' => 'For several decades, heart health improved steadily thanks to better treatments, fewer smokers, and greater public awareness. In recent years, however, that progress has slowed, reminding us that a healthy heart can never be taken for granted.', 'bn' => 'কয়েক দশক ধরে উন্নত চিকিৎসা, ধূমপায়ীর সংখ্যা কমে যাওয়া এবং জনসচেতনতা বাড়ার কারণে হৃদ্‌স্বাস্থ্য ধীরে ধীরে ভালো হয়েছে। তবে সাম্প্রতিক বছরগুলোতে সেই অগ্রগতি ধীর হয়ে গেছে, যা মনে করিয়ে দেয় যে সুস্থ হৃদ্‌যন্ত্রকে কখনোই অবহেলা করা যায় না।', 'fr' => 'Pendant plusieurs décennies, la santé cardiaque s\'est améliorée de façon constante grâce à de meilleurs traitements, à la baisse du tabagisme et à une plus grande sensibilisation du public. Ces dernières années pourtant, les progrès ont ralenti, ce qui nous rappelle qu\'un cœur en bonne santé n\'est jamais acquis.', 'es' => 'Durante varias décadas, la salud del corazón mejoró de forma constante gracias a mejores tratamientos, menos fumadores y una mayor conciencia pública. Sin embargo, en los últimos años ese progreso se ha frenado, lo que nos recuerda que un corazón sano nunca está garantizado.', 'ru' => 'На протяжении нескольких десятилетий здоровье сердца неуклонно улучшалось благодаря лучшему лечению, сокращению числа курильщиков и росту осведомлённости. Однако в последние годы прогресс замедлился, напоминая, что здоровое сердце нельзя принимать как должное.'],
        'heading1' => ['en' => 'What Drove the Progress', 'bn' => 'অগ্রগতির পেছনে কী ছিল', 'fr' => 'Les moteurs du progrès', 'es' => 'Qué impulsó el progreso', 'ru' => 'Что обеспечило прогресс'],
        'para1' => ['en' => 'Advances in emergency care, medicines that control blood pressure and cholesterol, and successful anti-smoking campaigns helped millions of people live longer, healthier lives.', 'bn' => 'জরুরি চিকিৎসার উন্নতি, রক্তচাপ ও কোলেস্টেরল নিয়ন্ত্রণের ওষুধ এবং সফল ধূমপানবিরোধী প্রচারণা লাখো মানুষকে দীর্ঘ ও সুস্থ জীবন যাপনে সাহায্য করেছে।', 'fr' => 'Les avancées des soins d\'urgence, les médicaments contre l\'hypertension et le cholestérol et le succès des campagnes antitabac ont permis à des millions de personnes de vivre plus longtemps et en meilleure santé.', 'es' => 'Los avances en la atención de urgencias, los medicamentos que controlan la presión arterial y el colesterol y las exitosas campañas contra el tabaco ayudaron a millones de personas a vivir más y mejor.', 'ru' => 'Развитие неотложной помощи, препараты для контроля давления и холестерина и успешные антитабачные кампании помогли миллионам людей прожить более долгую и здоровую жизнь.'],
        'heading2' => ['en' => 'Why Progress Is Slowing', 'bn' => 'অগ্রগতি কেন ধীর হয়ে যাচ্ছে', 'fr' => 'Pourquoi les progrès ralentissent', 'es' => 'Por qué se frena el progreso', 'ru' => 'Почему прогресс замедляется'],
        'para2' => ['en' => 'Less physical activity, unhealthy diets, rising rates of diabetes, and long hours of sitting are putting new pressure on the heart, even among younger adults.', 'bn' => 'কম শারীরিক পরিশ্রম, অস্বাস্থ্যকর খাবার, ডায়াবেটিস বেড়ে যাওয়া এবং দীর্ঘ সময় বসে থাকার কারণে তরুণদের মধ্যেও হৃদ্‌যন্ত্রের ওপর নতুন চাপ তৈরি হচ্ছে।', 'fr' => 'Le manque d\'activité physique, une alimentation déséquilibrée, la progression du diabète et les longues heures passées assis exercent une nouvelle pression sur le cœur, même chez les jeunes adultes.', 'es' => 'La falta de actividad física, las dietas poco saludables, el aumento de la diabetes y las largas horas sentados están poniendo nueva presión sobre el corazón, incluso entre los adultos jóvenes.', 'ru' => 'Недостаток движения, нездоровое питание, рост заболеваемости диабетом и долгие часы сидения создают новую нагрузку на сердце даже у молодых людей.'],
        'quote_title' => ['en' => 'Healthy Habits Start on Campus', 'bn' => 'সুস্থ অভ্যাস শুরু হোক ক্যাম্পাস থেকেই', 'fr' => 'Les bonnes habitudes commencent sur le campus', 'es' => 'Los hábitos saludables empiezan en el campus', 'ru' => 'Здоровые привычки начинаются в кампусе'],
        'quote_text' => ['en' => 'University life is the perfect time to build habits that last a lifetime. Small daily choices, like walking more and sleeping well, protect the heart for decades to come.', 'bn' => 'বিশ্ববিদ্যালয় জীবনই সারাজীবনের অভ্যাস গড়ে তোলার সেরা সময়। বেশি হাঁটা ও ভালো ঘুমের মতো ছোট ছোট দৈনন্দিন সিদ্ধান্ত আগামী বহু দশক হৃদ্‌যন্ত্রকে সুরক্ষিত রাখে।', 'fr' => 'La vie universitaire est le moment idéal pour prendre des habitudes durables. De petits choix quotidiens, comme marcher davantage et bien dormir, protègent le cœur pour des décennies.', 'es' => 'La vida universitaria es el momento perfecto para crear hábitos para toda la vida. Pequeñas decisiones diarias, como caminar más y dormir bien, protegen el corazón durante décadas.', 'ru' => 'Студенческие годы — идеальное время, чтобы сформировать привычки на всю жизнь. Небольшие ежедневные решения, например больше ходить пешком и хорошо высыпаться, защищают сердце на десятилетия вперёд.'],
        'quote_author' => ['en' => 'Prof. Daniel Morgan', 'bn' => 'অধ্যাপক ড্যানিয়েল মরগান', 'fr' => 'Pr Daniel Morgan', 'es' => 'Prof. Daniel Morgan', 'ru' => 'Проф. Дэниел Морган'],
        'after_quote' => ['en' => 'Through research, health screenings, and student wellness programmes, Unipix helps its community understand and reduce the risks of heart disease.', 'bn' => 'গবেষণা, স্বাস্থ্য পরীক্ষা ও শিক্ষার্থীদের সুস্থতা কর্মসূচির মাধ্যমে Unipix তার কমিউনিটিকে হৃদ্‌রোগের ঝুঁকি বুঝতে ও কমাতে সাহায্য করে।', 'fr' => 'Grâce à la recherche, aux dépistages et aux programmes de bien-être étudiant, Unipix aide sa communauté à comprendre et à réduire les risques de maladies cardiaques.', 'es' => 'A través de la investigación, los chequeos de salud y los programas de bienestar estudiantil, Unipix ayuda a su comunidad a comprender y reducir los riesgos de las enfermedades cardíacas.', 'ru' => 'С помощью исследований, медицинских осмотров и программ заботы о здоровье студентов Unipix помогает своему сообществу понимать и снижать риски сердечно-сосудистых заболеваний.'],
        'sub_title' => ['en' => 'Simple Steps for a Healthier Heart', 'bn' => 'সুস্থ হৃদ্‌যন্ত্রের জন্য সহজ কিছু পদক্ষেপ', 'fr' => 'Des gestes simples pour un cœur en meilleure santé', 'es' => 'Pasos sencillos para un corazón más sano', 'ru' => 'Простые шаги к здоровому сердцу'],
        'sub_text' => ['en' => 'Protecting your heart does not require dramatic changes. Simple habits, repeated every day, are the most effective.', 'bn' => 'হৃদ্‌যন্ত্র ভালো রাখতে বড় কোনো পরিবর্তনের দরকার নেই। প্রতিদিন মেনে চলা সহজ অভ্যাসগুলোই সবচেয়ে বেশি কার্যকর।', 'fr' => 'Protéger son cœur ne demande pas de grands bouleversements. Des habitudes simples, répétées chaque jour, sont les plus efficaces.', 'es' => 'Proteger el corazón no requiere cambios drásticos. Los hábitos sencillos, repetidos cada día, son los más eficaces.', 'ru' => 'Чтобы защитить сердце, не нужны радикальные перемены. Самые эффективные — простые привычки, которым следуешь каждый день.'],
        'checks' => ['en' => implode("\n", ['Stay active for at least 30 minutes a day', 'Choose fruits, vegetables, and whole grains', 'Limit salt, sugar, and processed foods', 'Avoid smoking and learn to manage stress', 'Get regular health check-ups']), 'bn' => implode("\n", ['প্রতিদিন অন্তত ৩০ মিনিট সক্রিয় থাকুন', 'ফল, শাকসবজি ও গোটা শস্য বেছে নিন', 'লবণ, চিনি ও প্রক্রিয়াজাত খাবার কম খান', 'ধূমপান এড়িয়ে চলুন এবং মানসিক চাপ সামলাতে শিখুন', 'নিয়মিত স্বাস্থ্য পরীক্ষা করান']), 'fr' => implode("\n", ['Bouger au moins 30 minutes par jour', 'Privilégier les fruits, les légumes et les céréales complètes', 'Limiter le sel, le sucre et les aliments transformés', 'Éviter le tabac et apprendre à gérer le stress', 'Faire des bilans de santé réguliers']), 'es' => implode("\n", ['Mantenerse activo al menos 30 minutos al día', 'Elegir frutas, verduras y cereales integrales', 'Limitar la sal, el azúcar y los alimentos procesados', 'Evitar el tabaco y aprender a manejar el estrés', 'Hacerse chequeos médicos periódicos']), 'ru' => implode("\n", ['Двигайтесь не менее 30 минут в день', 'Выбирайте фрукты, овощи и цельнозерновые продукты', 'Ограничьте соль, сахар и полуфабрикаты', 'Откажитесь от курения и научитесь справляться со стрессом', 'Регулярно проходите медицинские осмотры'])],
        'end_text' => ['en' => 'At Unipix, we believe that education and research can help every generation enjoy a longer, healthier life.', 'bn' => 'Unipix এ আমরা বিশ্বাস করি, শিক্ষা ও গবেষণা প্রতিটি প্রজন্মকে দীর্ঘ ও সুস্থ জীবন উপভোগে সাহায্য করতে পারে।', 'fr' => 'Chez Unipix, nous croyons que l\'éducation et la recherche peuvent aider chaque génération à vivre plus longtemps et en meilleure santé.', 'es' => 'En Unipix creemos que la educación y la investigación pueden ayudar a cada generación a disfrutar de una vida más larga y saludable.', 'ru' => 'В Unipix мы верим, что образование и наука помогают каждому поколению жить дольше и здоровее.'],
    ]],
];

/* Settings cards: which texts, image, links and show / hide switch each one owns. */
$BDP_GROUPS = [
    'crumb'    => ['name' => 'Breadcrumb', 'icon' => 'fa-route', 'image' => 'crumb_image', 'urls' => [], 'status' => '',
                   'hint' => 'Banner এর "Home › Blogs" লেখা, আর big title। প্রতিটা article এর নিজের big title article editor এ দেওয়া যায়'],
    'share'    => ['name' => 'Share Buttons', 'icon' => 'fa-share-nodes', 'image' => '', 'status' => 'share_status',
                   'urls' => ['share_facebook' => 'Facebook', 'share_instagram' => 'Instagram', 'share_linkedin' => 'LinkedIn', 'share_twitter' => 'Twitter / X', 'share_behance' => 'Behance'],
                   'hint' => 'Link এ <code>{url}</code> = এই article এর link, <code>{title}</code> = article title · link খালি রাখলে ওই icon দেখাবে না'],
    'form'     => ['name' => 'Review Form', 'icon' => 'fa-comments', 'image' => '', 'urls' => [], 'status' => 'form_status',
                   'hint' => 'Article এর নিচের "Share your opinion" form · পাঠানো review গুলো Student Reviews page এ দেখা যাবে'],
    'notfound' => ['name' => 'Not Found Message', 'icon' => 'fa-circle-exclamation', 'image' => '', 'urls' => [], 'status' => '',
                   'hint' => 'ভুল link বা hidden post খুললে এই লেখা দেখাবে'],
];

/* ---------- Helpers ---------- */
function bdp_langs()
{
    return ['en' => 'English', 'bn' => 'বাংলা', 'fr' => 'Français', 'es' => 'Español', 'ru' => 'Русский'];
}

function bdp_e($v)
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function bdp_attr_json($data)
{
    return bdp_e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function bdp_lower($v)
{
    return function_exists('mb_strtolower') ? mb_strtolower((string)$v, 'UTF-8') : strtolower((string)$v);
}

function bdp_flash($type, $text)
{
    $_SESSION['bdp_flash'] = ['type' => $type, 'text' => $text];
}

function bdp_back($anchor = '', $query = '')
{
    global $BDP_PAGE;
    header('Location: ' . $BDP_PAGE . ($query !== '' ? '?' . $query : '') . ($anchor !== '' ? '#' . $anchor : ''));
    exit();
}

function bdp_fail($text, $anchor = '', $query = '')
{
    bdp_flash('danger', $text);
    bdp_back($anchor, $query);
}

function bdp_csrf()
{
    if (empty($_SESSION['bdp_csrf'])) {
        $_SESSION['bdp_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['bdp_csrf'];
}

function bdp_csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . bdp_e(bdp_csrf()) . '">';
}

/* Posted text in 5 languages. Single-line fields have their spaces tidied; multi-line fields keep line breaks. */
function bdp_post_langs($prefix, $max = 255, $multiline = false)
{
    $out = [];
    foreach (array_keys(bdp_langs()) as $l) {
        $v = str_replace("\r\n", "\n", trim((string)($_POST[$prefix . '_' . $l] ?? '')));
        $v = $multiline ? preg_replace("/\n{3,}/", "\n\n", $v) : preg_replace('/\s+/u', ' ', $v);
        $out[$l] = mb_substr($v, 0, $max);
    }
    return $out;
}

function bdp_row_langs(array $row, $base)
{
    $out = [];
    foreach (array_keys(bdp_langs()) as $l) {
        $out[$l] = (string)($row[$base . '_' . $l] ?? '');
    }
    return $out;
}

function bdp_lang_cols($base, array $values)
{
    $out = [];
    foreach (array_keys(bdp_langs()) as $l) {
        $out[$base . '_' . $l] = (string)($values[$l] ?? '');
    }
    return $out;
}

function bdp_t(array $row, $base, $lang)
{
    $v = trim((string)($row[$base . '_' . $lang] ?? ''));
    return $v !== '' ? $v : trim((string)($row[$base . '_en'] ?? ''));
}

/* BN / FR / ES / RU chips: green = translated, grey = missing (website shows English). */
function bdp_chips(array $row, array $bases)
{
    $html = '<div class="bdp-chips">';
    foreach (bdp_langs() as $l => $name) {
        if ($l === 'en') {
            continue;
        }
        $done = true;
        foreach ($bases as $b) {
            if (trim((string)($row[$b . '_en'] ?? '')) === '') {
                continue;
            }
            if (trim((string)($row[$b . '_' . $l] ?? '')) === '') {
                $done = false;
            }
        }
        $html .= '<span class="bdp-chip ' . ($done ? 'ok' : 'miss') . '" title="' . bdp_e($name) . ': '
            . ($done ? 'translated' : 'missing, English is shown') . '">' . strtoupper($l) . '</span>';
    }
    return $html . '</div>';
}

function bdp_lang_tabs()
{
    $html = '<div class="bdp-lang-tabs" role="tablist">';
    foreach (bdp_langs() as $code => $name) {
        $html .= '<button type="button" class="bdp-lang-tab' . ($code === 'en' ? ' active' : '') . '" data-lang="' . $code . '">'
            . bdp_e($name) . ($code === 'en' ? ' <span class="bdp-req">*</span>' : '') . '</button>';
    }
    return $html . '</div>';
}

/* One input / textarea per language; only the active language is visible. */
function bdp_lang_input($name, array $values, $maxlength = 255, $placeholder = '', $required = true)
{
    $html = '';
    foreach (bdp_langs() as $code => $label) {
        $ph = $code === 'en' ? $placeholder : $label . ' (empty = English)';
        $html .= '<input type="text" class="bdp-input" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . bdp_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '" value="' . bdp_e($values[$code] ?? '') . '"'
            . ' placeholder="' . bdp_e($ph) . '"' . ($code === 'en' && $required ? ' required' : '') . '>';
    }
    return $html;
}

function bdp_lang_textarea($name, array $values, $maxlength = 10000, $placeholder = '', $rows = 4)
{
    $html = '';
    foreach (bdp_langs() as $code => $label) {
        $ph = $code === 'en' ? $placeholder : $label . ' (empty = English)';
        $html .= '<textarea class="bdp-input bdp-textarea" rows="' . (int)$rows . '" data-lang-pane="' . $code . '"' . ($code === 'en' ? '' : ' hidden')
            . ' name="' . bdp_e($name . '_' . $code) . '" maxlength="' . (int)$maxlength . '" placeholder="' . bdp_e($ph) . '">'
            . bdp_e($values[$code] ?? '') . '</textarea>';
    }
    return $html;
}

/* Date as the website shows it (English here), e.g. "20 Jan 2024, 10:30 pm". */
function bdp_date($value, $withTime = true)
{
    $ts = strtotime((string)$value);
    return $ts ? date($withTime ? 'j M Y, g:i a' : 'j M Y', $ts) : '';
}

function bdp_exec($conn, $sql, $types = '', array $params = [])
{
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

function bdp_rows($conn, $sql, $types = '', array $params = [])
{
    $rows = [];
    try {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return [];
        }
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($r = mysqli_fetch_assoc($res)) {
                $rows[] = $r;
            }
        }
        mysqli_stmt_close($stmt);
    } catch (Throwable $e) {
        return [];
    }
    return $rows;
}

/* INSERT ... ON DUPLICATE KEY UPDATE (the first column is the key). */
function bdp_upsert($conn, $table, array $data)
{
    $cols = array_keys($data);
    $updates = [];
    foreach (array_slice($cols, 1) as $c) {
        $updates[] = "`$c` = VALUES(`$c`)";
    }
    return bdp_exec($conn, "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")"
        . " ON DUPLICATE KEY UPDATE " . implode(', ', $updates), str_repeat('s', count($cols)), array_map('strval', array_values($data)));
}

function bdp_update_settings($conn, array $data)
{
    $sets = [];
    foreach (array_keys($data) as $c) {
        $sets[] = "`$c` = ?";
    }
    return bdp_exec($conn, "UPDATE blog_details_settings SET " . implode(', ', $sets) . " WHERE id = 1", str_repeat('s', count($data)), array_values($data));
}

/* Paths are stored relative to the website root; the admin lives one folder deeper. */
function bdp_img_src($path)
{
    $path = trim((string)$path);
    if ($path === '') {
        return '';
    }
    if (preg_match('~^(https?:)?//~i', $path)) {
        return $path;
    }
    return '../' . ltrim($path, '/');
}

/* Remove an uploaded image when nothing uses it any more (theme images are never deleted). */
function bdp_delete_upload($conn, $path)
{
    global $BDP_UPLOAD_WEB, $BDP_CRUMB_WEB, $BDP_LEGACY_WEB, $BDP_IMAGES;
    $path = (string)$path;
    if ($path === '' || strpos($path, '..') !== false) {
        return;
    }
    $okPrefix = false;
    foreach (array_merge([$BDP_UPLOAD_WEB, $BDP_CRUMB_WEB], $BDP_LEGACY_WEB) as $pre) {
        if (strpos($path, $pre) === 0) {
            $okPrefix = true;
        }
    }
    if (!$okPrefix) {
        return;
    }
    $where = implode(' OR ', array_map(function ($c) { return "`$c` = ?"; }, $BDP_IMAGES));
    if (bdp_rows($conn, "SELECT post_id FROM blog_post_details WHERE $where LIMIT 1", str_repeat('s', count($BDP_IMAGES)), array_fill(0, count($BDP_IMAGES), $path))) {
        return;
    }
    if (bdp_rows($conn, "SELECT id FROM blog_details_settings WHERE crumb_image = ? LIMIT 1", 's', [$path])) {
        return;
    }
    $disk = dirname(__DIR__) . '/' . $path;
    if (is_file($disk)) {
        @unlink($disk);
    }
}

/* Save an uploaded JPG/PNG/WEBP (max 5 MB). Returns the stored path, '' if no file, or sets $error. */
function bdp_upload_image($field, $prefix, &$error, $dir = null, $web = null)
{
    global $BDP_UPLOAD_DIR, $BDP_UPLOAD_WEB;
    if ($dir === null) {
        $dir = $BDP_UPLOAD_DIR;
    }
    if ($web === null) {
        $web = $BDP_UPLOAD_WEB;
    }
    $error = '';
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $error = 'Image upload failed. Please choose the image again.';
        return '';
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        $error = 'Images must be 5 MB or smaller.';
        return '';
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) {
        $error = 'Only JPG, PNG and WEBP images are allowed.';
        return '';
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        $error = 'Upload folder is not writable: ' . $web;
        return '';
    }
    $name = $prefix . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        $error = 'Could not save the uploaded image.';
        return '';
    }
    return $web . $name;
}

/* Image box: preview, file picker and a "remove / use default" tick. */
function bdp_imgbox($field, $current, $fallback, $label, $hint, $removeLabel)
{
    $shown = $current !== '' ? $current : $fallback;
    $blank = 'data:image/gif;base64,R0lGODlhAQABAAAAACw=';
    $html = '<div class="bdp-imgbox"><label>' . bdp_e($label) . '</label>'
        . '<img class="bdp-img-prev" src="' . bdp_e($shown !== '' ? bdp_img_src($shown) : $blank) . '"'
        . ' data-current="' . bdp_e($shown !== '' ? bdp_img_src($shown) : $blank) . '"'
        . ' data-default="' . bdp_e($fallback !== '' ? bdp_img_src($fallback) : $blank) . '" alt="">'
        . '<label class="bdp-file"><input type="file" name="img_' . bdp_e($field) . '" accept="image/jpeg,image/png,image/webp" data-bdp-img hidden>'
        . '<i class="fa-regular fa-image"></i> Choose image<small>' . bdp_e($hint) . '</small></label>';
    if ($current !== '') {
        $html .= '<label class="bdp-check"><input type="checkbox" name="remove_' . bdp_e($field) . '" value="1" data-bdp-img-default> ' . bdp_e($removeLabel) . '</label>';
    }
    return $html . '</div>';
}

/* Does this article have anything written in English? */
function bdp_has_content(array $article)
{
    global $BDP_FIELDS, $BDP_IMAGES;
    foreach (array_keys($BDP_FIELDS) as $b) {
        if (trim((string)($article[$b . '_en'] ?? '')) !== '') {
            return true;
        }
    }
    foreach ($BDP_IMAGES as $im) {
        if (trim((string)($article[$im] ?? '')) !== '') {
            return true;
        }
    }
    return false;
}

/* Default article rows for every blog card whose English title matches. */
function bdp_seed_articles($conn)
{
    global $BDP_DEFAULT_ARTICLES;
    $ok = true;
    foreach ($BDP_DEFAULT_ARTICLES as $a) {
        foreach (bdp_rows($conn, "SELECT id FROM blog_page_posts WHERE title_en = ?", 's', [$a['match']]) as $p) {
            $data = ['post_id' => (int)$p['id']];
            foreach ($a['fields'] as $b => $vals) {
                $data += bdp_lang_cols($b, $vals);
            }
            $ok = $ok && bdp_upsert($conn, 'blog_post_details', $data + $a['images']);
        }
    }
    return $ok;
}

/* One article field (all 5 languages) with its label and hint. */
function bdp_field($b, array $article, $placeholder = '', $rows = 4)
{
    global $BDP_FIELDS;
    $meta = $BDP_FIELDS[$b];
    $html = '<div class="bdp-field"><label>' . bdp_e($meta[1]) . ' <span class="bdp-lang-name" data-bdp-lang-name></span></label>';
    $html .= $meta[0] === 'text'
        ? bdp_lang_textarea($b, bdp_row_langs($article, $b), 10000, $placeholder, $rows)
        : bdp_lang_input($b, bdp_row_langs($article, $b), 255, $placeholder, false);
    if ($meta[2] !== '') {
        $html .= '<div class="bdp-help">' . bdp_e($meta[2]) . '</div>';
    }
    return $html . '</div>';
}

/* Translation chips for a group of page texts. */
function bdp_label_chips(array $labels, array $keys)
{
    $combo = [];
    foreach ($keys as $k) {
        foreach (array_keys(bdp_langs()) as $l) {
            $combo[$k . '_' . $l] = (string)($labels[$k]['text_' . $l] ?? '');
        }
    }
    return bdp_chips($combo, $keys);
}

/* ---------- Tables present? ---------- */
$bdpDbError = '';
foreach (['blog_details_settings' => 'blog_details.sql', 'blog_details_labels' => 'blog_details.sql', 'blog_post_details' => 'blog_details.sql', 'blog_page_posts' => 'blog_page.sql'] as $bdpTable => $bdpSql) {
    try {
        if (!mysqli_query($conn, "SELECT 1 FROM `$bdpTable` LIMIT 1")) {
            throw new Exception('missing');
        }
    } catch (Throwable $e) {
        $bdpDbError = "Table `$bdpTable` was not found. Import $bdpSql in phpMyAdmin.";
        break;
    }
}

/* ---------- Actions (Post / Redirect / Get) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($bdpDbError !== '') {
        bdp_fail($bdpDbError);
    }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(bdp_csrf(), $_POST['csrf'])) {
        bdp_fail('Your session expired. Please try again.');
    }
    $action = (string)($_POST['action'] ?? '');

    switch ($action) {
        /* ----- breadcrumb / share / review form / not found ----- */
        case 'group_save':
            $key = (string)($_POST['group'] ?? '');
            if (!isset($BDP_GROUPS[$key])) {
                bdp_fail('Unknown section.');
            }
            $grp = $BDP_GROUPS[$key];
            $anchor = 'bdp-' . $key;

            $labelRows = [];
            foreach ($BDP_LABEL_META as $lk => $meta) {
                if ($meta[0] !== $key) {
                    continue;
                }
                $v = bdp_post_langs($lk, $meta[2]);
                if ($v['en'] === '') {
                    bdp_fail('English text is required for "' . $meta[1] . '".', $anchor);
                }
                $labelRows[$lk] = $v;
            }
            $settings = [];
            foreach ($grp['urls'] as $col => $name) {
                $u = mb_substr(trim((string)($_POST[$col] ?? '')), 0, 500);
                if ($u !== '' && !preg_match('~^https?://[^\s<>"\']+$~i', $u)) {
                    bdp_fail($name . ' link must start with https:// (or leave it empty to hide the icon).', $anchor);
                }
                $settings[$col] = $u;
            }
            if ($grp['status'] !== '') {
                $settings[$grp['status']] = (($_POST['status'] ?? 'Active') === 'Inactive') ? 'Inactive' : 'Active';
            }

            $imgCol = $grp['image'];
            $oldImage = '';
            $newImage = '';
            if ($imgCol !== '') {
                $cur = bdp_rows($conn, "SELECT `$imgCol` AS img FROM blog_details_settings WHERE id = 1");
                $oldImage = $cur ? (string)$cur[0]['img'] : '';
                $newImage = bdp_upload_image('img_' . $imgCol, 'crumb', $upErr, $BDP_CRUMB_DIR, $BDP_CRUMB_WEB);
                if ($upErr !== '') {
                    bdp_fail($upErr, $anchor);
                }
                if ($newImage !== '') {
                    $settings[$imgCol] = $newImage;
                }
                elseif (!empty($_POST['remove_' . $imgCol])) $settings[$imgCol] = $BDP_DEFAULT_SETTINGS[$imgCol];
            }

            $ok = true;
            foreach ($labelRows as $lk => $v) {
                $ok = $ok && bdp_upsert($conn, 'blog_details_labels', ['label_key' => $lk] + bdp_lang_cols('text', $v));
            }
            if ($ok && $settings) {
                $ok = bdp_update_settings($conn, $settings);
            }
            if ($ok && $imgCol !== '' && isset($settings[$imgCol]) && $settings[$imgCol] !== $oldImage) {
                bdp_delete_upload($conn, $oldImage);
            }
            if (!$ok && $newImage !== '') {
                bdp_delete_upload($conn, $newImage);
            }
            bdp_flash($ok ? 'success' : 'danger', $ok ? $grp['name'] . ' saved.' : 'Could not save ' . $grp['name'] . '.');
            bdp_back($anchor);

        /* ----- one article (texts + 4 images) ----- */
        case 'article_save':
            $postId = (int)($_POST['post_id'] ?? 0);
            $post = bdp_rows($conn, "SELECT id FROM blog_page_posts WHERE id = ?", 'i', [$postId]);
            if (!$post) {
                bdp_fail('This blog post no longer exists.', 'bdp-articles');
            }
            $q = 'edit=' . $postId;

            $data = ['post_id' => $postId];
            foreach ($BDP_FIELDS as $b => $meta) {
                $v = bdp_post_langs($b, $meta[0] === 'text' ? 10000 : 255, $meta[0] === 'text');
                $hasOther = false;
                foreach ($v as $l => $t) {
                    if ($l !== 'en' && $t !== '') {
                        $hasOther = true;
                    }
                }
                if ($v['en'] === '' && $hasOther) {
                    bdp_fail('Please also write "' . $meta[1] . '" in English (it is shown when a translation is empty).', 'bdp-editor', $q);
                }
                $data += bdp_lang_cols($b, $v);
            }

            $old = bdp_rows($conn, "SELECT `" . implode('`, `', $BDP_IMAGES) . "` FROM blog_post_details WHERE post_id = ?", 'i', [$postId]);
            $old = $old ? $old[0] : array_fill_keys($BDP_IMAGES, '');
            $uploaded = [];
            foreach ($BDP_IMAGES as $im) {
                $new = bdp_upload_image('img_' . $im, 'post' . $postId, $upErr);
                if ($upErr !== '') {
                    foreach ($uploaded as $u) {
                        bdp_delete_upload($conn, $u);
                    }
                    bdp_fail($upErr, 'bdp-editor', $q);
                }
                if ($new !== '') {
                    $uploaded[] = $new;
                    $data[$im] = $new;
                }
                elseif (!empty($_POST['remove_' . $im])) $data[$im] = '';
                else $data[$im] = (string)$old[$im];
            }

            $ok = bdp_upsert($conn, 'blog_post_details', $data);
            if ($ok) {
                foreach ($BDP_IMAGES as $im) {
                    if ((string)$old[$im] !== $data[$im]) {
                        bdp_delete_upload($conn, $old[$im]);
                    }
                }
            } else {
                foreach ($uploaded as $u) {
                    bdp_delete_upload($conn, $u);
                }
            }
            bdp_flash($ok ? 'success' : 'danger', $ok ? 'Article saved.' : 'Could not save the article.');
            bdp_back('bdp-editor', $q);

        case 'article_clear':
            $postId = (int)($_POST['post_id'] ?? 0);
            $old = bdp_rows($conn, "SELECT `" . implode('`, `', $BDP_IMAGES) . "` FROM blog_post_details WHERE post_id = ?", 'i', [$postId]);
            $ok = bdp_exec($conn, "DELETE FROM blog_post_details WHERE post_id = ?", 'i', [$postId]);
            if ($ok && $old) {
                foreach ($old[0] as $img) {
                    bdp_delete_upload($conn, $img);
                }
            }
            bdp_flash($ok ? 'success' : 'danger', $ok ? 'Article cleared. The blog card still shows; its page now has only the title, date and image.' : 'Could not clear the article.');
            bdp_back('bdp-articles');

        /* ----- default texts, settings and articles (5 languages) ----- */
        case 'reset_all':
            $oldImages = [];
            foreach (bdp_rows($conn, "SELECT `" . implode('`, `', $BDP_IMAGES) . "` FROM blog_post_details") as $r) {
                foreach ($r as $img) {
                    $oldImages[] = $img;
                }
            }
            foreach (bdp_rows($conn, "SELECT crumb_image FROM blog_details_settings WHERE id = 1") as $r) {
                $oldImages[] = $r['crumb_image'];
            }
            try {
                mysqli_begin_transaction($conn);
            } catch (Throwable $e) {
            }
            $ok = bdp_update_settings($conn, $BDP_DEFAULT_SETTINGS) && bdp_exec($conn, "DELETE FROM blog_post_details");
            foreach ($BDP_DEFAULT_LABELS as $lk => $v) {
                $ok = $ok && bdp_upsert($conn, 'blog_details_labels', ['label_key' => $lk] + bdp_lang_cols('text', $v));
            }
            $ok = $ok && bdp_seed_articles($conn);
            try {
                $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
            } catch (Throwable $e) {
            }
            if ($ok) {
                foreach (array_unique($oldImages) as $img) {
                    bdp_delete_upload($conn, $img);
                }
            }
            bdp_flash($ok ? 'success' : 'danger', $ok ? 'Default texts and articles restored (5 languages).' : 'Could not restore the defaults.');
            bdp_back();

        default:
            bdp_fail('Unknown action.');
    }
}

/* ---------- Load ---------- */
$bdpFlash = $_SESSION['bdp_flash'] ?? null;
unset($_SESSION['bdp_flash']);
$BDP_LANG_LIST = bdp_langs();

$bdpLabels = [];
$bdpSet = [];
$bdpPosts = [];
$bdpArticles = [];
$bdpEdit = null;
$bdpEditArticle = [];
$bdpShowTime = true;
if ($bdpDbError === '') {
    // Every text with its saved value, or the default when it was never saved.
    foreach ($BDP_DEFAULT_LABELS as $lk => $v) {
        $bdpLabels[$lk] = bdp_lang_cols('text', $v);
    }
    foreach (bdp_rows($conn, "SELECT * FROM blog_details_labels") as $r) {
        $bdpLabels[$r['label_key']] = $r;
    }

    $rows = bdp_rows($conn, "SELECT * FROM blog_details_settings WHERE id = 1 LIMIT 1");
    if (!$rows) {
        bdp_upsert($conn, 'blog_details_settings', ['id' => 1] + $BDP_DEFAULT_SETTINGS);
        $rows = bdp_rows($conn, "SELECT * FROM blog_details_settings WHERE id = 1 LIMIT 1");
    }
    $bdpSet = $rows ? $rows[0] : $BDP_DEFAULT_SETTINGS;

    // Same order as the blog page: newest date first.
    $bdpPosts = bdp_rows($conn, "SELECT * FROM blog_page_posts ORDER BY published_at DESC, id ASC");
    foreach (bdp_rows($conn, "SELECT * FROM blog_post_details") as $r) {
        $bdpArticles[(int)$r['post_id']] = $r;
    }
    $st = bdp_rows($conn, "SELECT show_time FROM blog_page_settings WHERE id = 1");
    if ($st) {
        $bdpShowTime = $st[0]['show_time'] !== 'No';
    }

    $editId = (int)($_GET['edit'] ?? 0);
    foreach ($bdpPosts as $p) {
        if ((int)$p['id'] === $editId) {
            $bdpEdit = $p;
            $bdpEditArticle = $bdpArticles[$editId] ?? [];
        }
    }
}
$bdpWritten = 0;
foreach ($bdpPosts as $p) {
    if (bdp_has_content($bdpArticles[(int)$p['id']] ?? [])) {
        $bdpWritten++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Blog Details</title>
    <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="shortcut icon" href="images/fav.png" />
    <link rel="stylesheet" href="assets/css/all.min.css">

    <style>
        /* ===== Admin UI v3 — design system ===== */
        .bdp {
            --ink: #0b1020;
            --ink-2: #1b2240;
            --text: #111827;
            --muted: #6b7280;
            --line: #e6e8f0;
            --canvas: #f4f5fb;
            --card: #fff;
            --a: #5b5bf0;
            --a2: #8b5cf6;
            --a-soft: #eeefff;
            --ok: #059669;
            --ok-soft: #d9f7ea;
            --bad: #e11d48;
            --bad-soft: #ffe4ea;
            --warn: #d97706;
            --r: 18px;
            --sh:
                0 1px 2px rgba(16, 24, 60, 0.05),
                0 18px 40px -22px rgba(30, 32, 110, 0.28);
            max-width: 1320px;
            margin: 0 auto;
            color: var(--text);
            font-family:
                "Inter",
                "Segoe UI",
                system-ui,
                -apple-system,
                sans-serif;
            font-size: 14px;
            -webkit-font-smoothing: antialiased;
        }
        .bdp *,
        .bdp *::before,
        .bdp *::after {
            box-sizing: border-box;
        }
        .bdp h1,
        .bdp h2,
        .bdp h3,
        .bdp h4,
        .bdp h5 {
            font-family: inherit;
        }
        .main-panel {
            background: #f4f5fb !important;
        }
        .main-panel .content-wrapper {
            padding-left: 16px !important;
            padding-right: 16px !important;
            background: #f4f5fb !important;
        }

        /* hero */
        .bdp-hero {
            position: relative;
            overflow: hidden;
            border-radius: 24px;
            padding: 30px 32px 26px;
            margin: 0 0 18px;
            color: #fff;
            background:
                radial-gradient(
                    900px 300px at 100% -10%,
                    rgba(139, 92, 246, 0.55),
                    transparent 60%
                ),
                radial-gradient(
                    600px 260px at 0% 120%,
                    rgba(91, 91, 240, 0.5),
                    transparent 60%
                ),
                linear-gradient(135deg, #0b1020, #1b2240);
            box-shadow: 0 30px 60px -30px rgba(11, 16, 32, 0.7);
        }
        .bdp-hero::after {
            content: "";
            position: absolute;
            inset: 0;
            background-image: radial-gradient(
                rgba(255, 255, 255, 0.07) 1px,
                transparent 1px
            );
            background-size: 22px 22px;
            mask-image: linear-gradient(120deg, transparent 30%, #000);
            -webkit-mask-image: linear-gradient(120deg, transparent 30%, #000);
            pointer-events: none;
        }
        .bdp-hero > * {
            position: relative;
            z-index: 1;
        }
        .bdp-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 18px;
            flex-wrap: wrap;
        }
        .bdp-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #c7c9ff;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 999px;
            padding: 5px 12px;
        }
        .bdp h1 {
            margin: 12px 0 6px;
            font-size: 32px;
            line-height: 1.1;
            font-weight: 800;
            letter-spacing: -0.03em;
            color: #fff;
        }
        .bdp-sub {
            color: #b9bdd9;
            font-size: 13.5px;
            max-width: 640px;
            line-height: 1.55;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .bdp-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.16);
            color: #e5e7ff;
        }
        .bdp-pill code {
            color: #fde68a;
            font-size: 12px;
            font-weight: 700;
            background: none;
            padding: 0;
        }
        .bdp-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }
        .bdp-actions form,
        .bdp-inline {
            display: inline;
            margin: 0;
        }
        .bdp-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-top: 24px;
        }
        .bdp-stat {
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 16px;
            padding: 14px 16px;
            backdrop-filter: blur(6px);
        }
        .bdp-stat b {
            display: block;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1;
        }
        .bdp-stat span {
            display: block;
            margin-top: 6px;
            color: #b9bdd9;
            font-size: 12px;
            font-weight: 600;
        }
        @media (max-width: 800px) {
            .bdp-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .bdp h1 {
                font-size: 26px;
            }
            .bdp-hero {
                padding: 22px 20px;
            }
        }

        /* sticky jump nav */
        .bdp-nav,
        .bdp-jump {
            position: sticky;
            top: 64px;
            z-index: 20;
            display: flex;
            gap: 6px;
            flex-wrap: nowrap;
            overflow-x: auto;
            padding: 6px;
            margin: 0 0 20px;
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid var(--line);
            border-radius: 16px;
            box-shadow: var(--sh);
            scrollbar-width: none;
        }
        .bdp-nav::-webkit-scrollbar,
        .bdp-jump::-webkit-scrollbar {
            display: none;
        }
        .bdp-nav a,
        .bdp-jump a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 15px;
            border-radius: 11px;
            color: #475569;
            font-weight: 700;
            font-size: 13px;
            text-decoration: none;
            white-space: nowrap;
            border: 0;
            background: transparent;
            transition:
                background 0.15s,
                color 0.15s;
        }
        .bdp-nav a:hover,
        .bdp-jump a:hover {
            background: var(--a-soft);
            color: var(--a);
            text-decoration: none;
        }
        .bdp-nav a i,
        .bdp-jump a i {
            opacity: 0.8;
        }
        .bdp-jump {
            margin: 18px 0 0;
            position: static;
            box-shadow: none;
            background: #f8f9fe;
        }

        /* section cards */
        .bdp-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: var(--r);
            box-shadow: var(--sh);
            padding: 26px 28px;
            margin: 0 0 22px;
            scroll-margin-top: 130px;
        }
        .bdp-card[id] {
            scroll-margin-top: 130px;
        }
        .bdp-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .bdp h3 {
            margin: 0;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--ink);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .bdp h3 > i {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--a), var(--a2));
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            box-shadow: 0 10px 20px -8px rgba(91, 91, 240, 0.7);
        }
        .bdp-muted {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
            margin-top: 6px;
        }
        .bdp-req {
            color: var(--bad);
        }
        .bdp-mt {
            margin-top: 16px !important;
        }
        .bdp-help {
            color: var(--muted);
            font-size: 12px;
            margin-top: 6px;
        }

        /* buttons */
        .bdp-btn {
            border: 0;
            cursor: pointer;
            border-radius: 12px;
            padding: 11px 18px;
            font-weight: 700;
            font-size: 13.5px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            transition:
                transform 0.15s,
                box-shadow 0.15s,
                background 0.15s;
            line-height: 1.2;
        }
        .bdp-btn:hover {
            transform: translateY(-2px);
            text-decoration: none;
        }
        .bdp-btn-primary {
            background: linear-gradient(135deg, var(--a), var(--a2));
            color: #fff;
            box-shadow: 0 12px 22px -10px rgba(91, 91, 240, 0.9);
        }
        .bdp-btn-primary:hover {
            color: #fff;
            box-shadow: 0 16px 26px -10px rgba(91, 91, 240, 1);
        }
        .bdp-btn-danger {
            background: linear-gradient(135deg, #fb7185, var(--bad));
            color: #fff;
            box-shadow: 0 12px 22px -10px rgba(225, 29, 72, 0.8);
        }
        .bdp-btn-danger:hover {
            color: #fff;
        }
        .bdp-btn-light {
            background: #fff;
            color: var(--ink);
            border: 1px solid var(--line);
            box-shadow: 0 1px 2px rgba(16, 24, 60, 0.05);
        }
        .bdp-btn-light:hover {
            border-color: #c9cdea;
            color: var(--a);
        }
        .bdp-hero .bdp-btn-light {
            background: rgba(255, 255, 255, 0.1);
            color: #fff;
            border-color: rgba(255, 255, 255, 0.25);
            box-shadow: none;
        }
        .bdp-hero .bdp-btn-light:hover {
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
        }
        .bdp-hero .bdp-btn-primary {
            background: #fff;
            color: #3b3bd6;
            box-shadow: 0 12px 24px -10px rgba(0, 0, 0, 0.5);
        }
        .bdp-hero .bdp-btn-primary:hover {
            color: #3b3bd6;
        }
        .bdp-btn-sq {
            height: 44px;
        }

        /* alerts */
        .bdp-alert {
            position: relative;
            border-radius: 14px;
            padding: 13px 44px 13px 16px;
            margin: 16px 0 0;
            font-weight: 600;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .bdp-alert.ok {
            background: var(--ok-soft);
            color: #065f46;
            border: 1px solid #9fe8c9;
        }
        .bdp-alert.err {
            background: var(--bad-soft);
            color: #9f1239;
            border: 1px solid #fecdd6;
        }
        .bdp-alert-x {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
            color: inherit;
        }

        /* language tabs, chips */
        .bdp-lang-tabs {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 4px;
            margin: 0 0 16px;
            padding: 4px;
            background: #f1f2fa;
            border-radius: 13px;
            max-width: 100%;
        }
        .bdp-lang-tab {
            border: 0;
            background: transparent;
            border-radius: 10px;
            padding: 7px 15px;
            font-weight: 700;
            font-size: 12.5px;
            color: #5b6178;
            cursor: pointer;
            transition: all 0.15s;
        }
        .bdp-lang-tab:hover {
            background: #e5e7f6;
            color: var(--ink);
        }
        .bdp-lang-tab.active {
            background: #fff;
            color: var(--a);
            box-shadow: 0 3px 10px -2px rgba(60, 60, 160, 0.25);
        }
        .bdp-lang-scope [data-lang-pane][hidden] {
            display: none !important;
        }
        .bdp-lang-name {
            font-weight: 600;
            color: var(--a);
            font-size: 11px;
            text-transform: none;
            letter-spacing: 0;
        }
        .bdp-lang-now {
            position: sticky;
            top: 116px;
            z-index: 5;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(8px);
            padding: 8px 0;
        }
        .bdp-chips {
            display: flex;
            gap: 4px;
            margin-top: 6px;
            flex-wrap: wrap;
        }
        .bdp-chip {
            display: inline-block;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.04em;
            border-radius: 999px;
            padding: 3px 8px;
        }
        .bdp-chip.ok {
            background: var(--ok-soft);
            color: #047857;
        }
        .bdp-chip.miss {
            background: #f1f2f7;
            color: #9aa0b4;
            text-decoration: line-through;
        }

        /* form controls */
        .bdp label {
            display: block;
            margin: 0 0 7px;
            font-weight: 700;
            font-size: 12px;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #4b5266;
        }
        .bdp-input,
        .bdp-select {
            width: 100%;
            height: 46px;
            border-radius: 12px;
            border: 1.5px solid #dfe2ef;
            padding: 0 14px;
            font-size: 14.5px;
            outline: none;
            background: #fbfbfe;
            color: var(--text);
            transition:
                border-color 0.15s,
                box-shadow 0.15s,
                background 0.15s;
        }
        .bdp-input:hover,
        .bdp-select:hover {
            border-color: #c5cae4;
        }
        .bdp-input:focus,
        .bdp-select:focus {
            background: #fff;
            border-color: var(--a);
            box-shadow: 0 0 0 4px rgba(91, 91, 240, 0.15);
        }
        .bdp-textarea {
            height: auto;
            min-height: 100px;
            padding: 12px 14px;
            line-height: 1.55;
            resize: vertical;
        }
        .bdp-grid-4 {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .bdp-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
        @media (max-width: 1100px) {
            .bdp-grid-4 {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 700px) {
            .bdp-grid-4,
            .bdp-grid-2 {
                grid-template-columns: 1fr;
            }
        }
        .bdp-form-foot {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 22px;
            padding-top: 18px;
            border-top: 1px dashed var(--line);
        }
        .bdp input[type="checkbox"] {
            accent-color: var(--a);
            width: 16px;
            height: 16px;
        }
        .bdp-check {
            display: flex !important;
            align-items: center;
            gap: 9px;
            margin: 14px 0 0 !important;
            font-weight: 600 !important;
            font-size: 13px !important;
            text-transform: none !important;
            letter-spacing: 0 !important;
            color: #374151 !important;
            cursor: pointer;
        }

        /* upload */
        .bdp-file {
            display: block;
            width: 100%;
            border: 2px dashed #c9cdee;
            border-radius: 16px;
            background: linear-gradient(180deg, #fafaff, #f3f4ff);
            padding: 22px 14px;
            text-align: center;
            cursor: pointer;
            font-weight: 700;
            color: #2d3250;
            text-transform: none;
            letter-spacing: 0;
            font-size: 13.5px;
            transition: all 0.15s;
        }
        .bdp-file:hover {
            border-color: var(--a);
            background: #eef0ff;
            transform: translateY(-1px);
        }
        .bdp-file i {
            font-size: 26px;
            color: var(--a);
            display: block;
            margin-bottom: 8px;
        }
        .bdp-file small {
            display: block;
            color: #7c829c;
            font-weight: 500;
            margin-top: 5px;
            font-size: 12px;
        }
        .bdp-img-row {
            display: grid;
            grid-template-columns: 1fr 260px;
            gap: 18px;
            align-items: start;
            margin-top: 18px;
        }
        @media (max-width: 700px) {
            .bdp-img-row {
                grid-template-columns: 1fr;
            }
        }
        .bdp-img-prev {
            width: 100%;
            aspect-ratio: 5/3;
            object-fit: cover;
            border-radius: 14px;
            border: 1px solid var(--line);
            background: #f1f2fa;
            display: block;
        }
        .bdp-imgbox {
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 14px;
            background: #fafaff;
        }
        .bdp-imgbox .bdp-img-prev {
            aspect-ratio: 16/10;
            margin-bottom: 12px;
        }
        .bdp-imgbox .bdp-file {
            padding: 12px;
        }
        .bdp-imgbox .bdp-file i {
            font-size: 18px;
            margin-bottom: 4px;
        }
        .bdp-imgs {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        @media (max-width: 1300px) {
            .bdp-imgs {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 600px) {
            .bdp-imgs {
                grid-template-columns: 1fr;
            }
        }

        /* toolbar */
        .bdp-toolbar {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 10px;
            background: #f7f8fd;
            border: 1px solid var(--line);
            border-radius: 16px;
        }
        .bdp-toolbar > div {
            flex: 1 1 220px;
            min-width: 0;
        }
        .bdp-toolbar > div + div {
            flex: 0 0 190px;
        }
        .bdp-toolbar label {
            display: none;
        }
        .bdp-toolbar .bdp-input,
        .bdp-toolbar .bdp-select {
            background: #fff;
        }
        .bdp-toolbar .bdp-btn {
            flex: 0 0 auto;
        }

        /* table (articles list) */
        .bdp-tablewrap {
            border: 1px solid var(--line);
            border-radius: 16px;
            overflow: auto;
            background: #fff;
        }
        .bdp-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 900px;
        }
        .bdp-table thead th {
            background: #f7f8fd;
            padding: 13px 14px;
            text-align: left;
            font-weight: 800;
            font-size: 11px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #6b7186;
            border-bottom: 1px solid var(--line);
            white-space: nowrap;
        }
        .bdp-table td {
            padding: 14px;
            border-top: 1px solid #eff1f8;
            vertical-align: middle;
            font-size: 14px;
        }
        .bdp-table tbody tr:first-child td {
            border-top: 0;
        }
        .bdp-table tbody tr {
            transition: background 0.12s;
        }
        .bdp-table tbody tr:hover {
            background: #f8f8ff;
        }
        .bdp-thumb {
            width: 112px;
            height: auto;
            aspect-ratio: 5/3;
            object-fit: cover;
            border-radius: 12px;
            display: block;
            background: #f1f2fa;
            box-shadow: 0 6px 14px -6px rgba(16, 24, 60, 0.35);
        }
        .bdp-link {
            color: var(--muted);
            font-size: 12px;
            margin-top: 4px;
            word-break: break-all;
        }
        .bdp-level {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 800;
            color: #fff;
            background: var(--ink);
        }
        .bdp-date-cell {
            white-space: nowrap;
            font-weight: 700;
            color: #374151;
        }
        .bdp-date-cell small {
            display: block;
            font-weight: 600;
            color: var(--muted);
            margin-top: 3px;
        }
        .bdp-empty td {
            text-align: center;
            color: var(--muted);
            padding: 34px !important;
        }

        /* state badges & icon buttons */
        .bdp-badge {
            border: 0;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            font-weight: 800;
            font-size: 11.5px;
            transition: transform 0.15s;
        }
        .bdp-badge:hover {
            transform: scale(1.04);
        }
        .bdp-badge.active {
            background: var(--ok-soft);
            color: #047857;
        }
        .bdp-badge.inactive {
            background: var(--bad-soft);
            color: #be123c;
        }
        .bdp-badge.none {
            background: #f1f2f7;
            color: #6b7186;
        }
        .bdp-state {
            display: inline-block;
            font-size: 11px;
            font-weight: 800;
            border-radius: 999px;
            padding: 4px 10px;
            vertical-align: 3px;
            margin-left: 6px;
        }
        .bdp-state.on {
            background: var(--ok-soft);
            color: #047857;
        }
        .bdp-state.off {
            background: var(--bad-soft);
            color: #be123c;
        }
        .bdp-iconbtns,
        .bdp-actions-col {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }
        .bdp-icon {
            border: 0;
            width: 38px;
            height: 38px;
            border-radius: 12px;
            cursor: pointer;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition:
                transform 0.15s,
                box-shadow 0.15s;
            text-decoration: none;
        }
        .bdp-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 16px -8px rgba(16, 24, 60, 0.5);
            color: #fff;
        }
        .bdp-icon.edit {
            background: linear-gradient(135deg, #6366f1, #4f46e5);
        }
        .bdp-icon.del {
            background: linear-gradient(135deg, #fb7185, #e11d48);
        }
        .bdp-icon.view {
            background: linear-gradient(135deg, #38bdf8, #0ea5e9);
        }

        /* modal */
        body.bdp-modal-open {
            overflow: hidden !important;
        }
        .bdp-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(11, 16, 32, 0.6);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            display: none;
            align-items: flex-start;
            justify-content: center;
            padding: 24px;
            z-index: 9999;
            overflow-y: auto;
        }
        .bdp-backdrop.show {
            display: flex;
        }
        .bdp-modal {
            width: min(900px, 100%);
            background: #fff;
            border-radius: 24px;
            box-shadow: 0 40px 100px -20px rgba(11, 16, 32, 0.6);
            overflow: hidden;
            max-height: calc(100vh - 48px);
            display: flex;
            flex-direction: column;
            animation: bdppop 0.2s ease;
        }
        @keyframes bdppop {
            from {
                opacity: 0;
                transform: translateY(12px) scale(0.98);
            }
            to {
                opacity: 1;
                transform: none;
            }
        }
        .bdp-modal > form {
            display: flex;
            flex-direction: column;
            min-height: 0;
            max-height: calc(100vh - 48px);
            margin: 0;
        }
        .bdp-modal-sm {
            width: min(500px, 100%);
        }
        .bdp-modal-h {
            padding: 20px 26px;
            border-bottom: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex: 0 0 auto;
            background: linear-gradient(180deg, #f8f8ff, #fff);
        }
        .bdp-modal-h h3 {
            font-size: 19px;
        }
        .bdp-x {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            border: 1px solid var(--line);
            background: #fff;
            cursor: pointer;
            font-size: 22px;
            line-height: 1;
            color: #4b5266;
            transition: background 0.15s;
        }
        .bdp-x:hover {
            background: #f1f2fa;
        }
        .bdp-modal-b {
            padding: 22px 26px;
            overflow-y: auto;
            flex: 1 1 auto;
            min-height: 0;
        }
        .bdp-modal-f {
            padding: 16px 26px;
            border-top: 1px solid var(--line);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex: 0 0 auto;
            background: #fafaff;
        }
        @media (max-width: 700px) {
            .bdp-card {
                padding: 20px 18px;
            }
            .bdp-backdrop {
                padding: 10px;
            }
        }

        /* ---- blog-details.php admin specifics ---- */
        .bdp-split {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 300px;
            gap: 26px;
            align-items: start;
        }
        @media (max-width: 1100px) {
            .bdp-split {
                grid-template-columns: 1fr;
            }
        }
        .bdp-editor {
            border: 0;
            box-shadow:
                0 0 0 2px rgba(91, 91, 240, 0.35),
                var(--sh);
            background: linear-gradient(180deg, #fcfcff, #fff 160px);
        }
        .bdp-editor-top {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            align-items: flex-start;
            margin-bottom: 8px;
        }
        .bdp-part {
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 20px 22px;
            margin-top: 18px;
            background: #fff;
        }
        .bdp-part-h {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 800;
            font-size: 14.5px;
            color: var(--ink);
            margin-bottom: 16px;
        }
        .bdp-part-h .n {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 9px;
            background: linear-gradient(135deg, var(--a), var(--a2));
            color: #fff;
            font-size: 12.5px;
            box-shadow: 0 8px 14px -6px rgba(91, 91, 240, 0.8);
        }
        .bdp-tip {
            background: #f6f7ff;
            border: 1px dashed #c3c8ee;
            border-radius: 14px;
            padding: 13px 16px;
            color: #454c6e;
            font-size: 13px;
            line-height: 1.65;
            margin-top: 14px;
        }
        .bdp-foot {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 14px;
            flex-wrap: wrap;
            border-top: 1px dashed var(--line);
            padding-top: 18px;
            margin-top: 22px;
        }
        .bdp-foot-status {
            min-width: 240px;
        }
        .bdp-urls {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-top: 18px;
        }
        @media (max-width: 900px) {
            .bdp-urls {
                grid-template-columns: 1fr;
            }
        }
        .bdp-url-label i {
            width: 18px;
            text-align: center;
            margin-right: 4px;
            color: var(--a);
        }
        .bdp-table td b {
            color: var(--ink);
        }

        /* ===== Light hero (replaces the dark one) ===== */
        .bdp-hero {
            color: var(--ink);
            border: 1px solid #e3e5f6;
            background:
                radial-gradient(
                    520px 280px at 100% -10%,
                    rgba(167, 139, 250, 0.42),
                    transparent 65%
                ),
                radial-gradient(
                    460px 260px at 62% 125%,
                    rgba(56, 189, 248, 0.32),
                    transparent 65%
                ),
                radial-gradient(
                    420px 240px at 0% -10%,
                    rgba(253, 186, 140, 0.42),
                    transparent 65%
                ),
                #fff;
            box-shadow: 0 24px 50px -30px rgba(60, 60, 160, 0.45);
        }
        .bdp-hero::after {
            background-image: radial-gradient(
                rgba(91, 91, 240, 0.16) 1px,
                transparent 1px
            );
            mask-image: linear-gradient(120deg, transparent 35%, #000);
            -webkit-mask-image: linear-gradient(120deg, transparent 35%, #000);
        }
        .bdp-hero h1 {
            color: var(--ink);
        }
        .bdp-eyebrow {
            color: var(--a);
            background: #fff;
            border: 1px solid #dcdffa;
            box-shadow: 0 4px 12px -6px rgba(91, 91, 240, 0.5);
        }
        .bdp-sub {
            color: #555c7a;
        }
        .bdp-pill {
            background: #fff;
            border: 1px solid #dcdffa;
            color: var(--ink);
        }
        .bdp-pill code {
            color: var(--a);
        }
        .bdp-hero .bdp-btn-light {
            background: #fff;
            color: var(--ink);
            border: 1px solid #dcdffa;
            box-shadow: 0 6px 14px -8px rgba(60, 60, 160, 0.4);
        }
        .bdp-hero .bdp-btn-light:hover {
            background: #fff;
            color: var(--a);
            border-color: var(--a);
        }
        .bdp-hero .bdp-btn-primary {
            background: linear-gradient(135deg, var(--a), var(--a2));
            color: #fff;
            box-shadow: 0 12px 22px -10px rgba(91, 91, 240, 0.9);
        }
        .bdp-hero .bdp-btn-primary:hover {
            color: #fff;
        }
        .bdp-stat {
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid #e3e5f6;
            box-shadow: 0 10px 24px -16px rgba(60, 60, 160, 0.45);
        }
        .bdp-stat b {
            background: linear-gradient(135deg, var(--a), var(--a2));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            -webkit-text-fill-color: transparent;
        }
        .bdp-stat span {
            color: #5b6178;
        }
        .bdp-stat:nth-child(2) b {
            background: linear-gradient(135deg, #059669, #10b981);
            -webkit-background-clip: text;
            background-clip: text;
        }
        .bdp-stat:nth-child(3) b {
            background: linear-gradient(135deg, #d97706, #f59e0b);
            -webkit-background-clip: text;
            background-clip: text;
        }
        .bdp-stat:nth-child(4) b {
            background: linear-gradient(135deg, #0284c7, #38bdf8);
            -webkit-background-clip: text;
            background-clip: text;
        }
        .bdp-hero .bdp-alert.ok {
            background: var(--ok-soft);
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
                    <div class="bdp">
                        <!-- ===== Header ===== -->
                        <div class="bdp-hero">
                            <div class="bdp-top">
                                <div>
                                    <span class="bdp-eyebrow">
                                        <i class="fa-solid fa-layer-group"></i> Content manager
                                    </span>
                                    <h1>Blog Details Page</h1>
                                    <div class="bdp-sub">
                                        Write the full article for every blog card and manage the banner, share buttons and review form of 
                                        <span class="bdp-pill">
                                            <code>blog-details.php</code>
                                        </span>
                                    </div>
                                </div>

                                <?php if (!$bdpDbError): ?>
                                    <div class="bdp-actions">
                                        <a class="bdp-btn bdp-btn-light" href="../blog-details.php" target="_blank" rel="noopener">
                                            <i class="fa-solid fa-arrow-up-right-from-square"></i> View Page
                                        </a>
                                        <form method="post" onsubmit="return confirm('Reset the breadcrumb, share, review form and not-found texts, and write the 3 default articles again (5 languages)? Your current articles will be replaced.');">
                                            <?= bdp_csrf_field() ?>
                                            <input type="hidden" name="action" value="reset_all">
                                            <button type="submit" class="bdp-btn bdp-btn-light">
                                                <i class="fa-solid fa-rotate-left"></i> Reset Default
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if (!$bdpDbError): ?>
                                <div class="bdp-stats">
                                    <div class="bdp-stat"><b>
                                        <?= count($bdpPosts) ?></b>
                                        <span>Blog cards</span>
                                    </div>
                                    <div class="bdp-stat">
                                        <b><?= (int)$bdpWritten ?></b>
                                        <span>Articles written</span>
                                    </div>
                                    <div class="bdp-stat"><b>
                                        <?= max(0, count($bdpPosts) - (int)$bdpWritten) ?></b><span>Not written yet</span>
                                    </div>
                                    <div class="bdp-stat">
                                        <b>5</b>
                                        <span>Languages</span>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if ($bdpFlash): ?>
                                <div class="bdp-alert <?= $bdpFlash['type'] === 'success' ? 'ok' : 'err' ?>" role="alert">
                                    <i class="fa-solid <?= $bdpFlash['type'] === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                                    <?= bdp_e($bdpFlash['text']) ?>
                                    <button type="button" class="bdp-alert-x" onclick="this.parentNode.remove()" aria-label="Close">&times;</button>
                                </div>
                            <?php endif; ?>

                            <?php if ($bdpDbError): ?>
                                <div class="bdp-alert err">
                                    <i class="fa-solid fa-database"></i> <?= bdp_e($bdpDbError) ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!$bdpDbError): ?>
                            <nav class="bdp-nav" aria-label="Sections">
                                <?php if ($bdpEdit): ?>
                                    <a href="#bdp-editor"><i class="fa-solid fa-pen-to-square"></i> Editing article</a>
                                <?php endif; ?>
                                <a href="#bdp-articles"><i class="fa-solid fa-newspaper"></i> Articles</a>
                                <?php foreach ($BDP_GROUPS as $gk => $g): ?>
                                    <a href="#bdp-<?= $gk ?>"><i class="fa-solid <?= bdp_e($g['icon']) ?>"></i> <?= bdp_e($g['name']) ?></a>
                                <?php endforeach; ?>
                            </nav>
                        <?php endif; ?>

                        <?php if (!$bdpDbError): ?>
                            <?php if ($bdpEdit):
                                $ea = $bdpEditArticle;
                                $eid = (int)$bdpEdit['id'];
                                $allBases = array_keys($BDP_FIELDS);
                            ?>
                            <!-- ===== Article editor ===== -->
                            <form method="post" enctype="multipart/form-data" class="bdp-card bdp-editor bdp-lang-scope" id="bdp-editor">
                                <?= bdp_csrf_field() ?>
                                <input type="hidden" name="action" value="article_save">
                                <input type="hidden" name="post_id" value="<?= $eid ?>">

                                <div class="bdp-editor-top">
                                    <div>
                                        <h3><i class="fa-solid fa-pen-to-square"></i> Edit Article</h3>
                                    </div>
                                    <div class="bdp-actions">
                                        <a class="bdp-btn bdp-btn-light" href="../blog-details.php?id=<?= $eid ?>" target="_blank" rel="noopener">
                                            <i class="fa-solid fa-arrow-up-right-from-square"></i> View on website
                                        </a>
                                        <a class="bdp-btn bdp-btn-light" href="<?= bdp_e($BDP_PAGE) ?>#bdp-articles">
                                            <i class="fa-solid fa-xmark"></i> Close
                                        </a>
                                    </div>
                                </div>

                                <div class="bdp-lang-now">
                                    <?= bdp_lang_tabs() ?>
                                    <?= bdp_chips($ea, $allBases) ?>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">1</span> Title &amp; breadcrumb</div>
                                    <div class="bdp-grid-2">
                                        <?= bdp_field('detail_title', $ea, $bdpEdit['title_en']) ?>
                                        <?= bdp_field('crumb_title', $ea, $bdpLabels['crumb_title']['text_en'] ?? '') ?>
                                    </div>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">2</span> Images <span class="bdp-muted" style="font-weight:600">(same for every language · JPG, PNG, WEBP · max 5 MB)</span></div>
                                    <div class="bdp-imgs">
                                        <?= bdp_imgbox('featured_image', (string)($ea['featured_image'] ?? ''), (string)$bdpEdit['image'], 'Big top image', 'Empty = Blog card image · Best size: 1200 × 720 px', 'Use the blog card image') ?>
                                        <?= bdp_imgbox('image_1', (string)($ea['image_1'] ?? ''), '', 'Image row: left', 'Quote এর পরের লেখার নিচে · best 600 × 400', 'Remove this image') ?>
                                        <?= bdp_imgbox('image_2', (string)($ea['image_2'] ?? ''), '', 'Image row: right', 'Quote এর পরের লেখার নিচে · best 600 × 400', 'Remove this image') ?>
                                        <?= bdp_imgbox('image_3', (string)($ea['image_3'] ?? ''), '', 'Check list image', 'Check list এর বাম পাশে · best 500 × 340', 'Remove this image') ?>
                                    </div>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">3</span> Intro</div>
                                    <?= bdp_field('intro', $ea, '', 4) ?>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">4</span> Section 1</div>
                                    <?= bdp_field('heading1', $ea) ?>
                                    <div class="bdp-mt"><?= bdp_field('para1', $ea, '', 4) ?></div>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">5</span> Section 2</div>
                                    <?= bdp_field('heading2', $ea) ?>
                                    <div class="bdp-mt"><?= bdp_field('para2', $ea, '', 4) ?></div>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">6</span> Quote box</div>
                                    <?= bdp_field('quote_title', $ea) ?>
                                    <div class="bdp-mt"><?= bdp_field('quote_text', $ea, '', 3) ?></div>
                                    <div class="bdp-mt"><?= bdp_field('quote_author', $ea) ?></div>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">7</span> Text after the quote</div>
                                    <?= bdp_field('after_quote', $ea, '', 3) ?>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">8</span> Sub section</div>
                                    <?= bdp_field('sub_title', $ea) ?>
                                    <div class="bdp-mt"><?= bdp_field('sub_text', $ea, '', 3) ?></div>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">9</span> Check list</div>
                                    <?= bdp_field('checks', $ea, "First point\nSecond point\nThird point", 6) ?>
                                </div>

                                <div class="bdp-part">
                                    <div class="bdp-part-h"><span class="n">10</span> Ending text</div>
                                    <?= bdp_field('end_text', $ea, '', 3) ?>
                                </div>

                                <div class="bdp-foot">
                                    <div>
                                        <?php if ($ea): ?>
                                            <button
                                                type="button"
                                                class="bdp-btn bdp-btn-light"
                                                data-bdp-open="bdpClearModal"
                                                data-bdp-fill="<?= bdp_attr_json(['post_id' => $eid, '__text' => $bdpEdit['title_en']]) ?>"
                                            >
                                                <i class="fa-solid fa-eraser"></i> Clear article
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <button type="submit" class="bdp-btn bdp-btn-primary bdp-btn-sq">
                                        <i class="fa-solid fa-floppy-disk"></i> Save Article
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>

                        <!-- ===== Articles (one per blog card) ===== -->
                        <div class="bdp-card" id="bdp-articles">
                            <div class="bdp-head">
                                <div>
                                    <h3><i class="fa-solid fa-newspaper"></i> Articles</h3>
                                </div>
                            </div>

                            <div class="bdp-toolbar">
                                <div>
                                    <label>Search</label>
                                    <input type="text" class="bdp-input" data-bdp-filter placeholder="Search blog title (any language)...">
                                </div>
                                <div>
                                    <label>Article</label>
                                    <select class="bdp-select" data-bdp-status>
                                        <option value="">All</option>
                                        <option value="written">Written</option>
                                        <option value="empty">Not written</option>
                                    </select>
                                </div>
                                <button type="button" class="bdp-btn bdp-btn-light bdp-btn-sq" data-bdp-clear>
                                    <i class="fa-solid fa-rotate"></i> Reset
                                </button>
                            </div>

                            <div class="bdp-tablewrap">
                                <table class="bdp-table" id="bdpTable">
                                    <thead>
                                        <tr>
                                            <th style="width:50px">#</th>
                                            <th style="width:130px">Card image</th>
                                            <th>Blog post</th>
                                            <th style="width:210px">Article</th>
                                            <th style="width:140px">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!$bdpPosts): ?>
                                            <tr class="bdp-empty">
                                                <td colspan="5">No blog post yet. Add posts in <a href="web-blog.php">Blog Page</a> first.</td>
                                            </tr>
                                        <?php endif; ?>

                                        <?php foreach ($bdpPosts as $i => $p):
                                            $pid     = (int)$p['id'];
                                            $art     = $bdpArticles[$pid] ?? [];
                                            $written = bdp_has_content($art);
                                            $search  = [];

                                            foreach ($BDP_LANG_LIST as $l => $n) {
                                                $search[] = $p['title_' . $l];
                                                $search[] = $art['detail_title_' . $l] ?? '';
                                            }
                                        ?>
                                            <tr data-search="<?= bdp_e(bdp_lower(implode(' ', $search))) ?>" data-status="<?= $written ? 'written' : 'empty' ?>"<?= $bdpEdit && (int)$bdpEdit['id'] === $pid ? ' style="background:#eef2ff"' : '' ?>>
                                                <td><?= $i + 1 ?></td>
                                                <td>
                                                    <img class="bdp-thumb" src="<?= bdp_e(bdp_img_src($p['image'])) ?>" alt="">
                                                </td>
                                                <td>
                                                    <b><?= bdp_e($art['detail_title_en'] ?? '' ?: $p['title_en']) ?></b>
                                                    <div class="bdp-link">
                                                        <i class="fa-regular fa-calendar"></i> <?= bdp_e(bdp_date($p['published_at'], $bdpShowTime)) ?>
                                                        · <i class="fa-solid fa-link"></i> blog-details.php?id=<?= $pid ?>
                                                        <?php if ($p['status'] !== 'Active'): ?>
                                                            · <b style="color:#b91c1c">card hidden</b>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php if ($written): ?>
                                                        <span class="bdp-badge active">● Written</span>
                                                        <?= bdp_chips($art, array_keys($BDP_FIELDS)) ?>
                                                    <?php else: ?>
                                                        <span class="bdp-badge none">○ Not written</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="bdp-iconbtns">
                                                        <a class="bdp-icon edit" title="Edit article" href="<?= bdp_e($BDP_PAGE) ?>?edit=<?= $pid ?>#bdp-editor">
                                                            <i class="fa-solid fa-pen"></i>
                                                        </a>
                                                        <a class="bdp-icon view" title="View on website" href="../blog-details.php?id=<?= $pid ?>" target="_blank" rel="noopener">
                                                            <i class="fa-solid fa-eye"></i>
                                                        </a>
                                                        <?php if ($art): ?>
                                                            <button
                                                                type="button"
                                                                class="bdp-icon del"
                                                                title="Clear article"
                                                                data-bdp-open="bdpClearModal"
                                                                data-bdp-fill="<?= bdp_attr_json(['post_id' => $pid, '__text' => $p['title_en']]) ?>"
                                                            >
                                                                <i class="fa-solid fa-eraser"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>

                                        <?php if ($bdpPosts): ?>
                                            <tr class="bdp-no-match bdp-empty" style="display:none">
                                                <td colspan="5">No post matches the search.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- ===== Page texts: breadcrumb, share, review form, not found ===== -->
                        <?php foreach ($BDP_GROUPS as $gk => $g):
                            $keys = [];
                            foreach ($BDP_LABEL_META as $lk => $meta) {
                                if ($meta[0] === $gk) {
                                    $keys[] = $lk;
                                }
                            }
                            $on = $g['status'] === '' || ($bdpSet[$g['status']] ?? 'Active') === 'Active';
                        ?>
                            <form method="post" enctype="multipart/form-data" class="bdp-card bdp-lang-scope" id="bdp-<?= $gk ?>">
                                <?= bdp_csrf_field() ?>
                                <input type="hidden" name="action" value="group_save">
                                <input type="hidden" name="group" value="<?= $gk ?>">

                                <div class="bdp-head">
                                    <div>
                                        <h3>
                                            <i class="fa-solid <?= bdp_e($g['icon']) ?>"></i> <?= bdp_e($g['name']) ?>
                                            <?php if ($g['status'] !== ''): ?>
                                                <span class="bdp-state <?= $on ? 'on' : 'off' ?>"><?= $on ? 'Shown' : 'Hidden' ?></span>
                                            <?php endif; ?>
                                        </h3>
                                        <div class="bdp-muted"><?= $g['hint'] ?></div>
                                    </div>
                                    <?= bdp_label_chips($bdpLabels, $keys) ?>
                                </div>

                                <?= bdp_lang_tabs() ?>

                                <div class="<?= $g['image'] !== '' ? 'bdp-split' : '' ?>">
                                    <div class="bdp-grid-2">
                                        <?php foreach ($keys as $lk):
                                            $meta = $BDP_LABEL_META[$lk];
                                        ?>
                                            <div>
                                                <label>
                                                    <?= bdp_e($meta[1]) ?> <span class="bdp-req">*</span> <span class="bdp-lang-name" data-bdp-lang-name></span>
                                                </label>
                                                <?= bdp_lang_input($lk, bdp_row_langs($bdpLabels[$lk] ?? [], 'text'), $meta[2], $BDP_DEFAULT_LABELS[$lk]['en'] ?? '') ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <?php if ($g['image'] !== ''):
                                        $cur = (string)($bdpSet[$g['image']] ?? '');
                                        $def = (string)$BDP_DEFAULT_SETTINGS[$g['image']];
                                    ?>
                                        <?= bdp_imgbox($g['image'], $cur !== $def ? $cur : '', $def, 'Banner background image', 'Best size 1920 × 600', 'Use the default banner image again') ?>
                                    <?php endif; ?>
                                </div>

                                <?php if ($g['urls']): ?>
                                    <div class="bdp-urls">
                                        <?php
                                        $icons = [
                                            'share_facebook'  => 'fa-facebook-f',
                                            'share_instagram' => 'fa-instagram',
                                            'share_linkedin'  => 'fa-linkedin',
                                            'share_twitter'   => 'fa-twitter',
                                            'share_behance'   => 'fa-behance',
                                        ];
                                        foreach ($g['urls'] as $col => $name):
                                        ?>
                                            <div>
                                                <label class="bdp-url-label">
                                                    <i class="fa-brands <?= $icons[$col] ?>"></i> <?= bdp_e($name) ?>
                                                </label>
                                                <input
                                                    type="text"
                                                    class="bdp-input"
                                                    name="<?= $col ?>"
                                                    maxlength="500"
                                                    value="<?= bdp_e($bdpSet[$col] ?? '') ?>"
                                                    placeholder="empty = icon hidden"
                                                >
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="bdp-foot">
                                    <div class="bdp-foot-status">
                                        <?php if ($g['status'] !== ''): ?>
                                            <label>Show on the website</label>
                                            <select class="bdp-select" name="status">
                                                <option value="Active"<?= $on ? ' selected' : '' ?>>Show (Active)</option>
                                                <option value="Inactive"<?= $on ? '' : ' selected' ?>>Hide (Inactive)</option>
                                            </select>
                                        <?php endif; ?>
                                    </div>
                                    <button type="submit" class="bdp-btn bdp-btn-primary bdp-btn-sq">
                                        <i class="fa-solid fa-floppy-disk"></i> Save <?= bdp_e($g['name']) ?>
                                    </button>
                                </div>
                            </form>
                        <?php endforeach; ?>

                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!$bdpDbError): ?>
        <!-- ===== Modal: clear article ===== -->
        <div class="bdp-backdrop" id="bdpClearModal" aria-hidden="true">
            <div class="bdp-modal bdp-modal-sm bdp" role="dialog" aria-modal="true">
                <form method="post">
                    <?= bdp_csrf_field() ?>
                    <input type="hidden" name="action" value="article_clear">
                    <input type="hidden" name="post_id" value="">

                    <div class="bdp-modal-h">
                        <h3>Clear Article</h3>
                        <button type="button" class="bdp-x" data-bdp-close aria-label="Close">&times;</button>
                    </div>

                    <div class="bdp-modal-b">
                        এই article এর সব লেখা আর ছবি মুছে যাবে (৫ ভাষাতেই)। Blog card টা থাকবে, শুধু তার details page এ title, date আর card image দেখাবে।
                        <div style="margin-top:8px;font-weight:800" data-bdp-text></div>
                    </div>

                    <div class="bdp-modal-f">
                        <button type="button" class="bdp-btn bdp-btn-light" data-bdp-close>Cancel</button>
                        <button type="submit" class="bdp-btn bdp-btn-danger">
                            <i class="fa-solid fa-eraser"></i> Clear
                        </button>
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
        document.addEventListener('DOMContentLoaded', function () {
            const toggleLinks = document.querySelectorAll('#sidebar .menu-toggle');

            toggleLinks.forEach(function (link) {
                link.addEventListener('click', function (e) {
                    e.preventDefault();

                    const targetSelector = this.getAttribute('href');
                    const targetMenu = document.querySelector(targetSelector);

                    if (!targetMenu) return;

                    const isOpen = targetMenu.classList.contains('show');

                    document
                        .querySelectorAll('#sidebar .submenu.show')
                        .forEach(function (menu) {
                            if (menu !== targetMenu) {
                                menu.classList.remove('show');
                            }
                        });

                    document
                        .querySelectorAll('#sidebar .menu-toggle')
                        .forEach(function (item) {
                            if (item !== link) {
                                item.setAttribute('aria-expanded', 'false');
                            }
                        });

                    if (isOpen) {
                        targetMenu.classList.remove('show');
                        this.setAttribute('aria-expanded', 'false');
                    } else {
                        targetMenu.classList.add('show');
                        this.setAttribute('aria-expanded', 'true');
                    }
                });
            });
        });
    </script>

    <script>
        /* Blog Details admin */
        (function () {
            'use strict';
            const $ = (sel, root) => (root || document).querySelector(sel);
            const $$ = (sel, root) =>
                Array.from((root || document).querySelectorAll(sel));
            const LANG_NAMES = {
                en: 'English',
                bn: 'বাংলা',
                fr: 'Français',
                es: 'Español',
                ru: 'Русский',
            };

            /* ---------- Language tabs (each form has its own) ---------- */
            function setLang(scope, lang) {
                if (!scope) return;
                $$('.bdp-lang-tab', scope).forEach(t => {
                    if (t.closest('.bdp-lang-scope') === scope)
                        t.classList.toggle('active', t.dataset.lang === lang);
                });
                $$('[data-lang-pane]', scope).forEach(p => {
                    if (p.closest('.bdp-lang-scope') === scope)
                        p.hidden = p.dataset.langPane !== lang;
                });
                $$('[data-bdp-lang-name]', scope).forEach(n => {
                    n.textContent = '(' + (LANG_NAMES[lang] || lang) + ')';
                });
            }
            document.addEventListener('click', function (e) {
                const tab = e.target.closest('.bdp-lang-tab');
                if (tab) setLang(tab.closest('.bdp-lang-scope'), tab.dataset.lang);
            });
            
            document.addEventListener(
                'invalid',
                function (e) {
                    const pane = e.target.closest
                        ? e.target.closest('[data-lang-pane]')
                        : null;
                    if (pane && pane.hidden)
                        setLang(pane.closest('.bdp-lang-scope'), pane.dataset.langPane);
                },
                true,
            );
            $$('.bdp-lang-scope').forEach(s => setLang(s, 'en'));

            /* ---------- Modal ---------- */
            function openModal(id, opener) {
                const m = document.getElementById(id);
                if (!m) return;
                let fill = {};
                try {
                    fill = JSON.parse(opener.dataset.bdpFill || '{}');
                } catch (err) {
                    fill = {};
                }
                const form = $('form', m);
                form.reset();
                $$('input[type="hidden"]', form).forEach(h => {
                    if (h.name === 'csrf') return;
                    if (!('orig' in h.dataset)) h.dataset.orig = h.defaultValue;
                    h.value = h.dataset.orig;
                });
                Object.keys(fill).forEach(k => {
                    if (k.indexOf('__') === 0) return;
                    $$('[name="' + k + '"]', m).forEach(el => {
                        el.value = fill[k] === null ? '' : fill[k];
                    });
                });
                const text = $('[data-bdp-text]', m);
                if (text) text.textContent = fill.__text || '';
                m.classList.add('show');
                m.setAttribute('aria-hidden', 'false');
                document.body.classList.add('bdp-modal-open');
            }
            function closeModal(m) {
                if (!m) return;
                m.classList.remove('show');
                m.setAttribute('aria-hidden', 'true');
                if (!$('.bdp-backdrop.show'))
                    document.body.classList.remove('bdp-modal-open');
            }
            document.addEventListener('click', function (e) {
                const opener = e.target.closest('[data-bdp-open]');
                if (opener) {
                    e.preventDefault();
                    openModal(opener.dataset.bdpOpen, opener);
                    return;
                }
                const closer = e.target.closest('[data-bdp-close]');
                if (closer) {
                    closeModal(closer.closest('.bdp-backdrop'));
                    return;
                }
                if (e.target.classList && e.target.classList.contains('bdp-backdrop'))
                    closeModal(e.target);
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') $$('.bdp-backdrop.show').forEach(closeModal);
            });

            /* ---------- Image boxes: live preview + remove / default tick ---------- */
            $$('.bdp-imgbox').forEach(function (box) {
                const img = $('.bdp-img-prev', box),
                    file = $('[data-bdp-img]', box),
                    def = $('[data-bdp-img-default]', box);
                if (!img || !file) return;
                file.addEventListener('change', function () {
                    const f = this.files && this.files[0];
                    if (!f) {
                        img.src =
                            def && def.checked
                                ? img.dataset.default
                                : img.dataset.current;
                        return;
                    }
                    if (
                        ['image/jpeg', 'image/png', 'image/webp'].indexOf(f.type) ===
                            -1 ||
                        f.size > 5 * 1024 * 1024
                    ) {
                        alert('Please choose a JPG, PNG or WEBP image up to 5 MB.');
                        this.value = '';
                        img.src =
                            def && def.checked
                                ? img.dataset.default
                                : img.dataset.current;
                        return;
                    }
                    if (def) def.checked = false;
                    img.src = URL.createObjectURL(f);
                });
                if (def)
                    def.addEventListener('change', function () {
                        if (this.checked) {
                            file.value = '';
                            img.src = img.dataset.default;
                        } else {
                            img.src = img.dataset.current;
                        }
                    });
            });

            /* ---------- Article list filters ---------- */
            const q = $('[data-bdp-filter]'),
                st = $('[data-bdp-status]');
            function applyFilter() {
                const table = document.getElementById('bdpTable');
                if (!table) return;
                const qs = q ? q.value.trim().toLowerCase() : '';
                let shown = 0;
                const rows = $$('tbody tr[data-search]', table);
                rows.forEach(r => {
                    const ok =
                        (!qs || r.dataset.search.indexOf(qs) !== -1) &&
                        (!st || !st.value || r.dataset.status === st.value);
                    r.style.display = ok ? '' : 'none';
                    if (ok) shown++;
                });
                const none = $('tr.bdp-no-match', table);
                if (none) none.style.display = rows.length && !shown ? '' : 'none';
            }
            [q, st].forEach(el => {
                if (el) el.addEventListener(el === q ? 'input' : 'change', applyFilter);
            });
            const clr = $('[data-bdp-clear]');
            if (clr)
                clr.addEventListener('click', () => {
                    if (q) q.value = '';
                    if (st) st.value = '';
                    applyFilter();
                });
        })();
    </script>
</body>

</html>
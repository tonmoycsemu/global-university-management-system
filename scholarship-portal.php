<?php
include("admin/config.php");
um_ensure_schema($conn);   
include("includes/language.php");
require_once __DIR__ . '/includes/auth-helper.php';
mysqli_set_charset($conn, "utf8mb4");


$SP_TEXTS = [
    'sp_title' => ['en' => 'Scholarship Portal', 'bn' => 'বৃত্তি পোর্টাল', 'fr' => 'Portail des bourses', 'es' => 'Portal de becas', 'ru' => 'Портал стипендий'],
    'sp_intro' => ['en' => 'Apply for a Nexora University scholarship. No account is needed: fill in the form, verify your email and follow your application with a reference number.', 'bn' => 'নেক্সোরা ইউনিভার্সিটির বৃত্তির জন্য আবেদন করুন। কোনো অ্যাকাউন্ট লাগবে না: ফর্ম পূরণ করুন, ইমেইল যাচাই করুন এবং রেফারেন্স নম্বর দিয়ে আবেদনের অবস্থা দেখুন।', 'fr' => 'Postulez à une bourse de l\'Université Nexora. Aucun compte n\'est nécessaire : remplissez le formulaire, vérifiez votre e-mail et suivez votre demande avec un numéro de référence.', 'es' => 'Solicita una beca de la Universidad Nexora. No necesitas cuenta: completa el formulario, verifica tu correo y sigue tu solicitud con un número de referencia.', 'ru' => 'Подайте заявку на стипендию Университета Nexora. Учётная запись не нужна: заполните форму, подтвердите e-mail и следите за заявкой по её номеру.'],
    'sp_step1' => ['en' => 'Fill the application', 'bn' => 'আবেদন পূরণ করুন', 'fr' => 'Remplir la demande', 'es' => 'Completar la solicitud', 'ru' => 'Заполнить заявку'],
    'sp_step2' => ['en' => 'Verify your email', 'bn' => 'ইমেইল যাচাই করুন', 'fr' => 'Vérifier votre e-mail', 'es' => 'Verificar tu correo', 'ru' => 'Подтвердить e-mail'],
    'sp_step3' => ['en' => 'University review', 'bn' => 'বিশ্ববিদ্যালয়ের যাচাই', 'fr' => 'Examen par l\'université', 'es' => 'Revisión de la universidad', 'ru' => 'Рассмотрение университетом'],
    'sp_step4' => ['en' => 'Decision', 'bn' => 'সিদ্ধান্ত', 'fr' => 'Décision', 'es' => 'Decisión', 'ru' => 'Решение'],
    'sp_note' => ['en' => 'Your answers are private and only seen by the scholarship committee. One application at a time per email.', 'bn' => 'আপনার উত্তর গোপন থাকবে, শুধু বৃত্তি কমিটি দেখবে। একটি ইমেইলে একসময়ে একটি আবেদন।', 'fr' => 'Vos réponses sont confidentielles et vues uniquement par le comité des bourses. Une seule demande à la fois par e-mail.', 'es' => 'Tus respuestas son privadas y solo las ve el comité de becas. Una solicitud a la vez por correo.', 'ru' => 'Ваши ответы конфиденциальны и доступны только стипендиальной комиссии. Одна заявка за раз на один e-mail.'],
    'sp_not_ready' => ['en' => 'The scholarship system is not ready yet. Please contact the university.', 'bn' => 'বৃত্তি ব্যবস্থা এখনো প্রস্তুত নয়। অনুগ্রহ করে বিশ্ববিদ্যালয়ের সাথে যোগাযোগ করুন।', 'fr' => 'Le système de bourses n\'est pas encore prêt. Veuillez contacter l\'université.', 'es' => 'El sistema de becas aún no está listo. Por favor, contacta con la universidad.', 'ru' => 'Система стипендий ещё не готова. Пожалуйста, свяжитесь с университетом.'],
    'sp_form_h' => ['en' => 'Scholarship application', 'bn' => 'বৃত্তির আবেদন', 'fr' => 'Demande de bourse', 'es' => 'Solicitud de beca', 'ru' => 'Заявка на стипендию'],
    'sp_form_sub' => ['en' => 'Fill in every section. After you press Submit, we send a code to your email to confirm it is you.', 'bn' => 'প্রতিটি অংশ পূরণ করুন। জমা দিন চাপার পর আপনার ইমেইলে একটি কোড যাবে, যা দিয়ে নিশ্চিত হবে যে এটি আপনি।', 'fr' => 'Remplissez chaque section. Après l\'envoi, nous vous adressons un code par e-mail pour confirmer votre identité.', 'es' => 'Completa todas las secciones. Al pulsar Enviar, te mandamos un código al correo para confirmar que eres tú.', 'ru' => 'Заполните все разделы. После нажатия «Отправить» мы пришлём код на ваш e-mail, чтобы подтвердить, что это вы.'],
    'sp_logged_as' => ['en' => 'You are logged in as a student. Your name, email and Student ID come from your account.', 'bn' => 'আপনি শিক্ষার্থী হিসেবে লগইন করা আছেন। আপনার নাম, ইমেইল ও স্টুডেন্ট আইডি অ্যাকাউন্ট থেকে নেওয়া হয়েছে।', 'fr' => 'Vous êtes connecté en tant qu\'étudiant. Votre nom, votre e-mail et votre numéro étudiant viennent de votre compte.', 'es' => 'Has iniciado sesión como estudiante. Tu nombre, correo e ID de estudiante vienen de tu cuenta.', 'ru' => 'Вы вошли как студент. Имя, e-mail и номер студенческого берутся из вашей учётной записи.'],
    'sp_student_b' => ['en' => 'Nexora student', 'bn' => 'নেক্সোরা শিক্ষার্থী', 'fr' => 'Étudiant Nexora', 'es' => 'Estudiante de Nexora', 'ru' => 'Студент Nexora'],
    'sp_l_type' => ['en' => 'I am', 'bn' => 'আমি', 'fr' => 'Je suis', 'es' => 'Soy', 'ru' => 'Я'],
    'sp_type_student' => ['en' => 'A Nexora University student', 'bn' => 'নেক্সোরা ইউনিভার্সিটির শিক্ষার্থী', 'fr' => 'Étudiant de l\'Université Nexora', 'es' => 'Estudiante de la Universidad Nexora', 'ru' => 'Студент Университета Nexora'],
    'sp_type_intl' => ['en' => 'An international applicant', 'bn' => 'ইন্টারন্যাশনাল আবেদনকারী', 'fr' => 'Candidat international', 'es' => 'Solicitante internacional', 'ru' => 'Иностранный абитуриент'],
    'sp_type_other' => ['en' => 'Another applicant', 'bn' => 'অন্য আবেদনকারী', 'fr' => 'Autre candidat', 'es' => 'Otro solicitante', 'ru' => 'Другой заявитель'],
    'sp_l_ref' => ['en' => 'Student ID or passport number', 'bn' => 'স্টুডেন্ট আইডি বা পাসপোর্ট নম্বর', 'fr' => 'N° étudiant ou n° de passeport', 'es' => 'ID de estudiante o n.º de pasaporte', 'ru' => 'Номер студенческого или паспорта'],
    'sp_h_ref' => ['en' => 'Required for Nexora students, optional for others.', 'bn' => 'নেক্সোরা শিক্ষার্থীদের জন্য আবশ্যক, অন্যদের জন্য ঐচ্ছিক।', 'fr' => 'Obligatoire pour les étudiants Nexora, facultatif pour les autres.', 'es' => 'Obligatorio para estudiantes de Nexora, opcional para los demás.', 'ru' => 'Обязательно для студентов Nexora, для остальных необязательно.'],
    'sp_sec_personal' => ['en' => 'Personal information', 'bn' => 'ব্যক্তিগত তথ্য', 'fr' => 'Informations personnelles', 'es' => 'Información personal', 'ru' => 'Личные данные'],
    'sp_sec_academic' => ['en' => 'Academic information', 'bn' => 'শিক্ষাগত তথ্য', 'fr' => 'Informations académiques', 'es' => 'Información académica', 'ru' => 'Учебные данные'],
    'sp_sec_fin' => ['en' => 'Financial statement', 'bn' => 'আর্থিক বিবরণী', 'fr' => 'Situation financière', 'es' => 'Declaración financiera', 'ru' => 'Финансовые сведения'],
    'sp_l_name' => ['en' => 'Full name', 'bn' => 'পুরো নাম', 'fr' => 'Nom complet', 'es' => 'Nombre completo', 'ru' => 'Полное имя'],
    'sp_l_email' => ['en' => 'Email', 'bn' => 'ইমেইল', 'fr' => 'E-mail', 'es' => 'Correo electrónico', 'ru' => 'Эл. почта'],
    'sp_l_phone' => ['en' => 'Phone', 'bn' => 'ফোন', 'fr' => 'Téléphone', 'es' => 'Teléfono', 'ru' => 'Телефон'],
    'sp_l_dob' => ['en' => 'Date of birth', 'bn' => 'জন্মতারিখ', 'fr' => 'Date de naissance', 'es' => 'Fecha de nacimiento', 'ru' => 'Дата рождения'],
    'sp_l_gender' => ['en' => 'Gender', 'bn' => 'লিঙ্গ', 'fr' => 'Genre', 'es' => 'Género', 'ru' => 'Пол'],
    'sp_select' => ['en' => 'Select', 'bn' => 'বেছে নিন', 'fr' => 'Sélectionner', 'es' => 'Seleccionar', 'ru' => 'Выберите'],
    'sp_g_male' => ['en' => 'Male', 'bn' => 'পুরুষ', 'fr' => 'Homme', 'es' => 'Hombre', 'ru' => 'Мужской'],
    'sp_g_female' => ['en' => 'Female', 'bn' => 'নারী', 'fr' => 'Femme', 'es' => 'Mujer', 'ru' => 'Женский'],
    'sp_g_other' => ['en' => 'Other', 'bn' => 'অন্যান্য', 'fr' => 'Autre', 'es' => 'Otro', 'ru' => 'Другой'],
    'sp_l_country' => ['en' => 'Country', 'bn' => 'দেশ', 'fr' => 'Pays', 'es' => 'País', 'ru' => 'Страна'],
    'sp_l_citizenship' => ['en' => 'Citizenship', 'bn' => 'নাগরিকত্ব', 'fr' => 'Nationalité', 'es' => 'Ciudadanía', 'ru' => 'Гражданство'],
    'sp_l_college' => ['en' => 'University / College', 'bn' => 'বিশ্ববিদ্যালয় / কলেজ', 'fr' => 'Université / Collège', 'es' => 'Universidad / Colegio', 'ru' => 'Университет / колледж'],
    'sp_l_gpa' => ['en' => 'Current GPA / CGPA', 'bn' => 'বর্তমান GPA / CGPA', 'fr' => 'GPA / CGPA actuel', 'es' => 'GPA / CGPA actual', 'ru' => 'Текущий GPA / CGPA'],
    'sp_h_gpa' => ['en' => 'Scale 0 to 5 (e.g. 3.75)', 'bn' => '০ থেকে ৫ স্কেল (যেমন ৩.৭৫)', 'fr' => 'Échelle de 0 à 5 (ex. 3,75)', 'es' => 'Escala de 0 a 5 (p. ej. 3,75)', 'ru' => 'Шкала от 0 до 5 (например, 3,75)'],
    'sp_l_scholarship' => ['en' => 'Scholarship', 'bn' => 'বৃত্তি', 'fr' => 'Bourse', 'es' => 'Beca', 'ru' => 'Стипендия'],
    'sp_l_currency' => ['en' => 'Currency of the amounts', 'bn' => 'টাকার অঙ্কের মুদ্রা', 'fr' => 'Devise des montants', 'es' => 'Moneda de los importes', 'ru' => 'Валюта сумм'],
    'sp_l_income' => ['en' => 'Family monthly income', 'bn' => 'পরিবারের মাসিক আয়', 'fr' => 'Revenu mensuel de la famille', 'es' => 'Ingreso mensual familiar', 'ru' => 'Ежемесячный доход семьи'],
    'sp_l_source' => ['en' => 'Main source of income', 'bn' => 'আয়ের প্রধান উৎস', 'fr' => 'Principale source de revenu', 'es' => 'Principal fuente de ingresos', 'ru' => 'Основной источник дохода'],
    'sp_src_1' => ['en' => 'Salary / Job', 'bn' => 'বেতন / চাকরি', 'fr' => 'Salaire / Emploi', 'es' => 'Salario / Empleo', 'ru' => 'Зарплата / работа'],
    'sp_src_2' => ['en' => 'Business', 'bn' => 'ব্যবসা', 'fr' => 'Commerce', 'es' => 'Negocio', 'ru' => 'Бизнес'],
    'sp_src_3' => ['en' => 'Agriculture', 'bn' => 'কৃষি', 'fr' => 'Agriculture', 'es' => 'Agricultura', 'ru' => 'Сельское хозяйство'],
    'sp_src_4' => ['en' => 'Remittance (abroad)', 'bn' => 'প্রবাসী আয় (রেমিট্যান্স)', 'fr' => 'Transferts de l\'étranger', 'es' => 'Remesas (del exterior)', 'ru' => 'Денежные переводы из-за рубежа'],
    'sp_src_5' => ['en' => 'Pension / Allowance', 'bn' => 'পেনশন / ভাতা', 'fr' => 'Pension / Allocation', 'es' => 'Pensión / Subsidio', 'ru' => 'Пенсия / пособие'],
    'sp_src_6' => ['en' => 'Other', 'bn' => 'অন্যান্য', 'fr' => 'Autre', 'es' => 'Otro', 'ru' => 'Другое'],
    'sp_l_members' => ['en' => 'Family members', 'bn' => 'পরিবারের সদস্য সংখ্যা', 'fr' => 'Membres de la famille', 'es' => 'Miembros de la familia', 'ru' => 'Члены семьи'],
    'sp_l_dependents' => ['en' => 'Dependent members', 'bn' => 'নির্ভরশীল সদস্য', 'fr' => 'Personnes à charge', 'es' => 'Miembros dependientes', 'ru' => 'Иждивенцы'],
    'sp_h_dependents' => ['en' => 'Children, elders or ill members', 'bn' => 'শিশু, বয়স্ক বা অসুস্থ সদস্য', 'fr' => 'Enfants, personnes âgées ou malades', 'es' => 'Niños, mayores o miembros enfermos', 'ru' => 'Дети, пожилые или больные члены семьи'],
    'sp_l_expense' => ['en' => 'Family monthly expense', 'bn' => 'পরিবারের মাসিক খরচ', 'fr' => 'Dépenses mensuelles de la famille', 'es' => 'Gasto mensual familiar', 'ru' => 'Ежемесячные расходы семьи'],
    'sp_l_loan' => ['en' => 'Does your family have a loan?', 'bn' => 'আপনার পরিবারের কি কোনো ঋণ আছে?', 'fr' => 'Votre famille a-t-elle un prêt ?', 'es' => '¿Tu familia tiene algún préstamo?', 'ru' => 'Есть ли у вашей семьи кредит?'],
    'sp_no' => ['en' => 'No', 'bn' => 'না', 'fr' => 'Non', 'es' => 'No', 'ru' => 'Нет'],
    'sp_yes' => ['en' => 'Yes', 'bn' => 'হ্যাঁ', 'fr' => 'Oui', 'es' => 'Sí', 'ru' => 'Да'],
    'sp_l_loan_d' => ['en' => 'Loan details', 'bn' => 'ঋণের বিবরণ', 'fr' => 'Détails du prêt', 'es' => 'Detalles del préstamo', 'ru' => 'Сведения о кредите'],
    'sp_if_yes' => ['en' => '(if yes)', 'bn' => '(থাকলে)', 'fr' => '(si oui)', 'es' => '(si es así)', 'ru' => '(если да)'],
    'sp_optional' => ['en' => '(optional)', 'bn' => '(ঐচ্ছিক)', 'fr' => '(facultatif)', 'es' => '(opcional)', 'ru' => '(необязательно)'],
    'sp_l_assets' => ['en' => 'Land, house or other assets', 'bn' => 'জমি, বাড়ি বা অন্যান্য সম্পদ', 'fr' => 'Terrain, maison ou autres biens', 'es' => 'Terrenos, vivienda u otros bienes', 'ru' => 'Земля, дом или другое имущество'],
    'sp_l_reason' => ['en' => 'Why do you need this scholarship?', 'bn' => 'এই বৃত্তি কেন আপনার দরকার?', 'fr' => 'Pourquoi avez-vous besoin de cette bourse ?', 'es' => '¿Por qué necesitas esta beca?', 'ru' => 'Почему вам нужна эта стипендия?'],
    'sp_h_reason' => ['en' => 'At least 50 characters.', 'bn' => 'কমপক্ষে ৫০ অক্ষর।', 'fr' => 'Au moins 50 caractères.', 'es' => 'Al menos 50 caracteres.', 'ru' => 'Не менее 50 символов.'],
    'sp_declare' => ['en' => 'I declare that all information I gave is true. I understand that false information can cancel my application.', 'bn' => 'আমি ঘোষণা করছি যে আমার দেওয়া সব তথ্য সত্য। আমি জানি, ভুল তথ্য দিলে আমার আবেদন বাতিল হতে পারে।', 'fr' => 'Je déclare que toutes les informations fournies sont exactes. Je comprends que de fausses informations peuvent entraîner l\'annulation de ma demande.', 'es' => 'Declaro que toda la información que he proporcionado es verdadera. Entiendo que la información falsa puede anular mi solicitud.', 'ru' => 'Заявляю, что все указанные мною сведения верны. Я понимаю, что ложные сведения могут привести к отмене моей заявки.'],
    'sp_submit' => ['en' => 'Submit application', 'bn' => 'আবেদন জমা দিন', 'fr' => 'Envoyer la demande', 'es' => 'Enviar solicitud', 'ru' => 'Отправить заявку'],
    /* email code step */
    'sp_otp_h' => ['en' => 'Check your email', 'bn' => 'আপনার ইমেইল দেখুন', 'fr' => 'Consultez votre e-mail', 'es' => 'Revisa tu correo', 'ru' => 'Проверьте почту'],
    'sp_otp_sub' => ['en' => 'We sent a 6-digit code to {email}. Enter it below to submit your application. The code is valid for 10 minutes.', 'bn' => '{email} ঠিকানায় একটি ৬ অঙ্কের কোড পাঠানো হয়েছে। আবেদন জমা দিতে নিচে কোডটি লিখুন। কোডটি ১০ মিনিট বৈধ।', 'fr' => 'Nous avons envoyé un code à 6 chiffres à {email}. Saisissez-le ci-dessous pour envoyer votre demande. Le code est valable 10 minutes.', 'es' => 'Enviamos un código de 6 dígitos a {email}. Escríbelo abajo para enviar tu solicitud. El código es válido durante 10 minutos.', 'ru' => 'Мы отправили 6-значный код на {email}. Введите его ниже, чтобы отправить заявку. Код действует 10 минут.'],
    'sp_otp_l' => ['en' => 'Verification code', 'bn' => 'যাচাইকরণ কোড', 'fr' => 'Code de vérification', 'es' => 'Código de verificación', 'ru' => 'Код подтверждения'],
    'sp_otp_btn' => ['en' => 'Verify and submit', 'bn' => 'যাচাই করে জমা দিন', 'fr' => 'Vérifier et envoyer', 'es' => 'Verificar y enviar', 'ru' => 'Подтвердить и отправить'],
    'sp_otp_resend' => ['en' => 'Send a new code', 'bn' => 'নতুন কোড পাঠান', 'fr' => 'Envoyer un nouveau code', 'es' => 'Enviar un código nuevo', 'ru' => 'Отправить новый код'],
    'sp_otp_edit' => ['en' => 'Edit application', 'bn' => 'আবেদন সম্পাদনা করুন', 'fr' => 'Modifier la demande', 'es' => 'Editar solicitud', 'ru' => 'Изменить заявку'],
    'sp_otp_sent' => ['en' => 'A new code was sent to your email.', 'bn' => 'আপনার ইমেইলে নতুন কোড পাঠানো হয়েছে।', 'fr' => 'Un nouveau code a été envoyé à votre e-mail.', 'es' => 'Se envió un código nuevo a tu correo.', 'ru' => 'Новый код отправлен на ваш e-mail.'],
    /* done */
    'sp_done_h' => ['en' => 'Application submitted', 'bn' => 'আবেদন জমা হয়েছে', 'fr' => 'Demande envoyée', 'es' => 'Solicitud enviada', 'ru' => 'Заявка отправлена'],
    'sp_done_ref' => ['en' => 'Your reference number', 'bn' => 'আপনার রেফারেন্স নম্বর', 'fr' => 'Votre numéro de référence', 'es' => 'Tu número de referencia', 'ru' => 'Номер вашей заявки'],
    'sp_done_keep' => ['en' => 'Keep this number. We also sent it to your email. Use it with your email in "Check application status" to follow your application.', 'bn' => 'নম্বরটি সংরক্ষণ করুন। এটি আপনার ইমেইলেও পাঠানো হয়েছে। আবেদনের অবস্থা জানতে "আবেদনের স্ট্যাটাস দেখুন" অংশে ইমেইলসহ এটি দিন।', 'fr' => 'Conservez ce numéro. Nous l\'avons aussi envoyé par e-mail. Utilisez-le avec votre e-mail dans « Suivre ma demande ».', 'es' => 'Guarda este número. También lo enviamos a tu correo. Úsalo junto con tu correo en «Consultar el estado» para seguir tu solicitud.', 'ru' => 'Сохраните этот номер. Мы также отправили его на ваш e-mail. Укажите его вместе с e-mail в разделе «Проверить статус заявки».'],
    'sp_done_new' => ['en' => 'Back to the scholarship page', 'bn' => 'বৃত্তি পেজে ফিরে যান', 'fr' => 'Retour à la page des bourses', 'es' => 'Volver a la página de becas', 'ru' => 'Вернуться на страницу стипендий'],
    'sp_conf_subject' => ['en' => 'Scholarship application {ref} received', 'bn' => 'বৃত্তির আবেদন {ref} গ্রহণ করা হয়েছে', 'fr' => 'Demande de bourse {ref} reçue', 'es' => 'Solicitud de beca {ref} recibida', 'ru' => 'Заявка на стипендию {ref} получена'],
    'sp_conf_body' => ['en' => "Hello {name},\n\nWe received your scholarship application ({scholarship}).\nReference number: {ref}\n\nYou can check the status on the Scholarship Portal with this email and the reference number.\n\nNexora University", 'bn' => "হ্যালো {name},\n\nআমরা আপনার বৃত্তির আবেদন ({scholarship}) পেয়েছি।\nরেফারেন্স নম্বর: {ref}\n\nএই ইমেইল ও রেফারেন্স নম্বর দিয়ে বৃত্তি পোর্টালে আবেদনের অবস্থা দেখতে পারবেন।\n\nনেক্সোরা ইউনিভার্সিটি", 'fr' => "Bonjour {name},\n\nNous avons bien reçu votre demande de bourse ({scholarship}).\nNuméro de référence : {ref}\n\nVous pouvez suivre son état sur le Portail des bourses avec cet e-mail et ce numéro.\n\nUniversité Nexora", 'es' => "Hola {name}:\n\nHemos recibido tu solicitud de beca ({scholarship}).\nNúmero de referencia: {ref}\n\nPuedes consultar el estado en el Portal de becas con este correo y el número de referencia.\n\nUniversidad Nexora", 'ru' => "Здравствуйте, {name}!\n\nМы получили вашу заявку на стипендию ({scholarship}).\nНомер заявки: {ref}\n\nСтатус можно проверить на портале стипендий по этому e-mail и номеру заявки.\n\nУниверситет Nexora"],
    /* status check */
    'sp_status_h' => ['en' => 'Check application status', 'bn' => 'আবেদনের স্ট্যাটাস দেখুন', 'fr' => 'Suivre ma demande', 'es' => 'Consultar el estado', 'ru' => 'Проверить статус заявки'],
    'sp_status_sub' => ['en' => 'Already applied? Enter your email and reference number.', 'bn' => 'আগেই আবেদন করেছেন? আপনার ইমেইল ও রেফারেন্স নম্বর দিন।', 'fr' => 'Déjà candidat ? Saisissez votre e-mail et votre numéro de référence.', 'es' => '¿Ya enviaste tu solicitud? Escribe tu correo y tu número de referencia.', 'ru' => 'Уже подали заявку? Введите e-mail и номер заявки.'],
    'sp_l_refno' => ['en' => 'Reference number', 'bn' => 'রেফারেন্স নম্বর', 'fr' => 'Numéro de référence', 'es' => 'Número de referencia', 'ru' => 'Номер заявки'],
    'sp_status_btn' => ['en' => 'Check status', 'bn' => 'স্ট্যাটাস দেখুন', 'fr' => 'Voir l\'état', 'es' => 'Ver estado', 'ru' => 'Проверить'],
    'sp_status_nf' => ['en' => 'No application was found for this email and reference number.', 'bn' => 'এই ইমেইল ও রেফারেন্স নম্বরে কোনো আবেদন পাওয়া যায়নি।', 'fr' => 'Aucune demande trouvée pour cet e-mail et ce numéro.', 'es' => 'No se encontró ninguna solicitud con este correo y número.', 'ru' => 'Заявка с таким e-mail и номером не найдена.'],
    'sp_submitted_on' => ['en' => 'submitted {date}', 'bn' => 'জমা দেওয়া হয়েছে {date}', 'fr' => 'envoyée le {date}', 'es' => 'enviada el {date}', 'ru' => 'отправлена {date}'],
    'sp_hint_rejected' => ['en' => 'This application was not approved. You may submit a new one.', 'bn' => 'এই আবেদন অনুমোদিত হয়নি। আপনি নতুন আবেদন করতে পারেন।', 'fr' => 'Cette demande n\'a pas été approuvée. Vous pouvez en envoyer une nouvelle.', 'es' => 'Esta solicitud no fue aprobada. Puedes enviar una nueva.', 'ru' => 'Эта заявка не была одобрена. Вы можете подать новую.'],
    'sp_st_new' => ['en' => 'Submitted', 'bn' => 'জমা হয়েছে', 'fr' => 'Envoyée', 'es' => 'Enviada', 'ru' => 'Отправлена'],
    'sp_st_review' => ['en' => 'Under review', 'bn' => 'যাচাই চলছে', 'fr' => 'En cours d\'examen', 'es' => 'En revisión', 'ru' => 'На рассмотрении'],
    'sp_st_approved' => ['en' => 'Approved', 'bn' => 'অনুমোদিত', 'fr' => 'Approuvée', 'es' => 'Aprobada', 'ru' => 'Одобрена'],
    'sp_st_rejected' => ['en' => 'Not approved', 'bn' => 'অনুমোদিত হয়নি', 'fr' => 'Non approuvée', 'es' => 'No aprobada', 'ru' => 'Не одобрена'],
    /* errors */
    'sp_e_csrf' => ['en' => 'Your session expired. Please reload the page and try again.', 'bn' => 'আপনার সেশনের মেয়াদ শেষ। পেজ রিলোড করে আবার চেষ্টা করুন।', 'fr' => 'Votre session a expiré. Veuillez recharger la page et réessayer.', 'es' => 'Tu sesión ha caducado. Recarga la página e inténtalo de nuevo.', 'ru' => 'Сеанс истёк. Перезагрузите страницу и попробуйте снова.'],
    'sp_e_dup' => ['en' => 'An application with this email is already in progress. Use "Check application status" below.', 'bn' => 'এই ইমেইলে একটি আবেদন ইতিমধ্যে চলমান আছে। নিচের "আবেদনের স্ট্যাটাস দেখুন" ব্যবহার করুন।', 'fr' => 'Une demande avec cet e-mail est déjà en cours. Utilisez « Suivre ma demande » ci-dessous.', 'es' => 'Ya hay una solicitud en curso con este correo. Usa «Consultar el estado» abajo.', 'ru' => 'Заявка с этим e-mail уже рассматривается. Воспользуйтесь разделом «Проверить статус заявки» ниже.'],
    'sp_e_name' => ['en' => 'Please enter your full name.', 'bn' => 'অনুগ্রহ করে আপনার পুরো নাম লিখুন।', 'fr' => 'Veuillez saisir votre nom complet.', 'es' => 'Escribe tu nombre completo.', 'ru' => 'Укажите полное имя.'],
    'sp_e_email' => ['en' => 'Please enter a valid email address.', 'bn' => 'অনুগ্রহ করে সঠিক ইমেইল ঠিকানা দিন।', 'fr' => 'Veuillez saisir une adresse e-mail valide.', 'es' => 'Introduce un correo electrónico válido.', 'ru' => 'Введите корректный e-mail.'],
    'sp_e_atype' => ['en' => 'Please choose who you are.', 'bn' => 'আপনি কে তা বেছে নিন।', 'fr' => 'Veuillez indiquer votre profil.', 'es' => 'Indica quién eres.', 'ru' => 'Укажите, кто вы.'],
    'sp_e_ref' => ['en' => 'Please enter your Student ID.', 'bn' => 'অনুগ্রহ করে আপনার স্টুডেন্ট আইডি দিন।', 'fr' => 'Veuillez saisir votre numéro étudiant.', 'es' => 'Introduce tu ID de estudiante.', 'ru' => 'Укажите номер студенческого.'],
    'sp_e_phone' => ['en' => 'Please enter a valid phone number.', 'bn' => 'অনুগ্রহ করে সঠিক ফোন নম্বর দিন।', 'fr' => 'Veuillez saisir un numéro de téléphone valide.', 'es' => 'Introduce un número de teléfono válido.', 'ru' => 'Введите корректный номер телефона.'],
    'sp_e_dob' => ['en' => 'Please enter a valid date of birth.', 'bn' => 'অনুগ্রহ করে সঠিক জন্মতারিখ দিন।', 'fr' => 'Veuillez saisir une date de naissance valide.', 'es' => 'Introduce una fecha de nacimiento válida.', 'ru' => 'Введите корректную дату рождения.'],
    'sp_e_gender' => ['en' => 'Please select your gender.', 'bn' => 'অনুগ্রহ করে আপনার লিঙ্গ বেছে নিন।', 'fr' => 'Veuillez sélectionner votre genre.', 'es' => 'Selecciona tu género.', 'ru' => 'Выберите ваш пол.'],
    'sp_e_country' => ['en' => 'Please enter your country.', 'bn' => 'অনুগ্রহ করে আপনার দেশ লিখুন।', 'fr' => 'Veuillez saisir votre pays.', 'es' => 'Introduce tu país.', 'ru' => 'Укажите вашу страну.'],
    'sp_e_citizen' => ['en' => 'Please enter your citizenship.', 'bn' => 'অনুগ্রহ করে আপনার নাগরিকত্ব লিখুন।', 'fr' => 'Veuillez saisir votre nationalité.', 'es' => 'Introduce tu ciudadanía.', 'ru' => 'Укажите ваше гражданство.'],
    'sp_e_college' => ['en' => 'Please enter your university / college.', 'bn' => 'অনুগ্রহ করে আপনার বিশ্ববিদ্যালয় / কলেজ লিখুন।', 'fr' => 'Veuillez saisir votre université / collège.', 'es' => 'Introduce tu universidad / colegio.', 'ru' => 'Укажите ваш университет / колледж.'],
    'sp_e_gpa' => ['en' => 'GPA must be a number between 0 and 5.', 'bn' => 'GPA ০ থেকে ৫ এর মধ্যে একটি সংখ্যা হতে হবে।', 'fr' => 'Le GPA doit être un nombre entre 0 et 5.', 'es' => 'El GPA debe ser un número entre 0 y 5.', 'ru' => 'GPA должен быть числом от 0 до 5.'],
    'sp_e_type' => ['en' => 'Please choose a scholarship.', 'bn' => 'অনুগ্রহ করে একটি বৃত্তি বেছে নিন।', 'fr' => 'Veuillez choisir une bourse.', 'es' => 'Elige una beca.', 'ru' => 'Выберите стипендию.'],
    'sp_e_currency' => ['en' => 'Please choose a currency.', 'bn' => 'অনুগ্রহ করে একটি মুদ্রা বেছে নিন।', 'fr' => 'Veuillez choisir une devise.', 'es' => 'Elige una moneda.', 'ru' => 'Выберите валюту.'],
    'sp_e_income' => ['en' => 'Please enter your family\'s monthly income.', 'bn' => 'অনুগ্রহ করে পরিবারের মাসিক আয় লিখুন।', 'fr' => 'Veuillez saisir le revenu mensuel de votre famille.', 'es' => 'Introduce el ingreso mensual de tu familia.', 'ru' => 'Укажите ежемесячный доход вашей семьи.'],
    'sp_e_source' => ['en' => 'Please choose the main source of income.', 'bn' => 'অনুগ্রহ করে আয়ের প্রধান উৎস বেছে নিন।', 'fr' => 'Veuillez choisir la principale source de revenu.', 'es' => 'Elige la principal fuente de ingresos.', 'ru' => 'Выберите основной источник дохода.'],
    'sp_e_members' => ['en' => 'Family members must be between 1 and 30.', 'bn' => 'পরিবারের সদস্য সংখ্যা ১ থেকে ৩০ এর মধ্যে হতে হবে।', 'fr' => 'Le nombre de membres de la famille doit être entre 1 et 30.', 'es' => 'Los miembros de la familia deben ser entre 1 y 30.', 'ru' => 'Число членов семьи должно быть от 1 до 30.'],
    'sp_e_dep' => ['en' => 'Dependents cannot be more than the family members.', 'bn' => 'নির্ভরশীল সদস্য পরিবারের মোট সদস্যের চেয়ে বেশি হতে পারে না।', 'fr' => 'Les personnes à charge ne peuvent pas dépasser le nombre de membres de la famille.', 'es' => 'Los dependientes no pueden superar los miembros de la familia.', 'ru' => 'Иждивенцев не может быть больше, чем членов семьи.'],
    'sp_e_expense' => ['en' => 'Please enter your monthly family expense.', 'bn' => 'অনুগ্রহ করে পরিবারের মাসিক খরচ লিখুন।', 'fr' => 'Veuillez saisir les dépenses mensuelles de la famille.', 'es' => 'Introduce el gasto mensual de tu familia.', 'ru' => 'Укажите ежемесячные расходы семьи.'],
    'sp_e_long' => ['en' => 'Assets / loan details are too long (max 1000 characters).', 'bn' => 'সম্পদ / ঋণের বিবরণ খুব বড় (সর্বোচ্চ ১০০০ অক্ষর)।', 'fr' => 'Les détails des biens / du prêt sont trop longs (1000 caractères max).', 'es' => 'Los detalles de bienes / préstamo son demasiado largos (máx. 1000 caracteres).', 'ru' => 'Сведения об имуществе / кредите слишком длинные (не более 1000 символов).'],
    'sp_e_loan' => ['en' => 'Please describe your family\'s loan.', 'bn' => 'অনুগ্রহ করে পরিবারের ঋণের বিবরণ লিখুন।', 'fr' => 'Veuillez décrire le prêt de votre famille.', 'es' => 'Describe el préstamo de tu familia.', 'ru' => 'Опишите кредит вашей семьи.'],
    'sp_e_reason' => ['en' => 'Please explain why you need the scholarship (50 to 2000 characters).', 'bn' => 'কেন বৃত্তি দরকার তা লিখুন (৫০ থেকে ২০০০ অক্ষর)।', 'fr' => 'Expliquez pourquoi vous avez besoin de la bourse (50 à 2000 caractères).', 'es' => 'Explica por qué necesitas la beca (de 50 a 2000 caracteres).', 'ru' => 'Объясните, зачем вам нужна стипендия (от 50 до 2000 символов).'],
    'sp_e_declare' => ['en' => 'Please confirm the declaration.', 'bn' => 'অনুগ্রহ করে ঘোষণাটি নিশ্চিত করুন।', 'fr' => 'Veuillez confirmer la déclaration.', 'es' => 'Confirma la declaración.', 'ru' => 'Подтвердите заявление.'],
    'sp_e_fail' => ['en' => 'Sorry, your application could not be submitted. Please try again.', 'bn' => 'দুঃখিত, আপনার আবেদন জমা দেওয়া যায়নি। আবার চেষ্টা করুন।', 'fr' => 'Désolé, votre demande n\'a pas pu être envoyée. Veuillez réessayer.', 'es' => 'Lo sentimos, no se pudo enviar tu solicitud. Inténtalo de nuevo.', 'ru' => 'К сожалению, заявку не удалось отправить. Попробуйте ещё раз.'],
    'sp_e_code_format' => ['en' => 'Enter the 6-digit code from the email.', 'bn' => 'ইমেইলের ৬ অঙ্কের কোডটি লিখুন।', 'fr' => 'Saisissez le code à 6 chiffres reçu par e-mail.', 'es' => 'Escribe el código de 6 dígitos del correo.', 'ru' => 'Введите 6-значный код из письма.'],
    'sp_e_code_invalid' => ['en' => 'Wrong code. {left} tries left.', 'bn' => 'কোডটি ভুল। আর {left} বার চেষ্টা করতে পারবেন।', 'fr' => 'Code incorrect. Il reste {left} essai(s).', 'es' => 'Código incorrecto. Te quedan {left} intentos.', 'ru' => 'Неверный код. Осталось попыток: {left}.'],
    'sp_e_code_expired' => ['en' => 'The code has expired. Send a new code.', 'bn' => 'কোডের মেয়াদ শেষ। নতুন কোড পাঠান।', 'fr' => 'Le code a expiré. Demandez un nouveau code.', 'es' => 'El código ha caducado. Envía un código nuevo.', 'ru' => 'Срок действия кода истёк. Запросите новый код.'],
    'sp_e_code_locked' => ['en' => 'Too many wrong codes. Send a new code.', 'bn' => 'অনেকবার ভুল কোড দেওয়া হয়েছে। নতুন কোড পাঠান।', 'fr' => 'Trop de codes incorrects. Demandez un nouveau code.', 'es' => 'Demasiados códigos incorrectos. Envía un código nuevo.', 'ru' => 'Слишком много неверных попыток. Запросите новый код.'],
    'sp_e_wait' => ['en' => 'Please wait {s} seconds before asking for a new code.', 'bn' => 'নতুন কোড চাওয়ার আগে {s} সেকেন্ড অপেক্ষা করুন।', 'fr' => 'Veuillez patienter {s} secondes avant de demander un nouveau code.', 'es' => 'Espera {s} segundos antes de pedir un código nuevo.', 'ru' => 'Подождите {s} с, прежде чем запрашивать новый код.'],
    'sp_e_toomany' => ['en' => 'Too many codes were requested. Please try again in an hour.', 'bn' => 'অনেকবার কোড চাওয়া হয়েছে। এক ঘণ্টা পরে আবার চেষ্টা করুন।', 'fr' => 'Trop de codes demandés. Réessayez dans une heure.', 'es' => 'Se pidieron demasiados códigos. Inténtalo de nuevo en una hora.', 'ru' => 'Запрошено слишком много кодов. Попробуйте через час.'],
    'sp_e_mail' => ['en' => 'We could not send the email. Check the address and try again.', 'bn' => 'ইমেইল পাঠানো যায়নি। ঠিকানা দেখে আবার চেষ্টা করুন।', 'fr' => 'Impossible d\'envoyer l\'e-mail. Vérifiez l\'adresse et réessayez.', 'es' => 'No pudimos enviar el correo. Revisa la dirección e inténtalo de nuevo.', 'ru' => 'Не удалось отправить письмо. Проверьте адрес и попробуйте снова.'],
    'sp_e_session' => ['en' => 'Your application was not found any more. Please fill in the form again.', 'bn' => 'আপনার আবেদন আর পাওয়া যাচ্ছে না। অনুগ্রহ করে ফর্মটি আবার পূরণ করুন।', 'fr' => 'Votre demande n\'a plus été trouvée. Veuillez remplir à nouveau le formulaire.', 'es' => 'Ya no se encuentra tu solicitud. Vuelve a completar el formulario.', 'ru' => 'Заявка больше не найдена. Заполните форму ещё раз.'],
];
function sp($key, $vars = []) {
    global $conn, $SP_TEXTS;
    $v = at($conn, 'scholarship_portal', $key, $vars);
    if ($v !== $key) return $v;
    $row = $SP_TEXTS[$key] ?? null;
    if ($row === null) return $key;
    $lang = auth_lang();
    $v = trim((string)($row[$lang] ?? '')) !== '' ? $row[$lang] : $row['en'];
    foreach ($vars as $k => $x) $v = str_replace('{' . $k . '}', (string)$x, $v);
    return $v;
}
function spe($key, $vars = []) { return ah(sp($key, $vars)); }

/* ---------- logged-in student (optional) ---------- */
$spStudent = null;
try {
    if (!empty($_SESSION['student_id'])) {
        $st = mysqli_prepare($conn, "SELECT full_name, student_id, email, phone FROM student_accounts WHERE student_id=? AND status='active' LIMIT 1");
        mysqli_stmt_bind_param($st, "s", $_SESSION['student_id']);
        mysqli_stmt_execute($st);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
        if ($r) $spStudent = $r;
    }
} catch (Throwable $e) { error_log('[scholarship-portal] ' . $e->getMessage()); }

/* ---------- is the database ready? ---------- */
$spSchemaOk = true;
try {
    mysqli_query($conn, "SELECT ref_no, email_verified, applicant_type, need_score FROM scholarship_applications LIMIT 1");
} catch (Throwable $e) {
    $spSchemaOk = false;
    error_log('[scholarship-portal] run nexora_scholarship_portal.sql: ' . $e->getMessage());
}

/* ---------- options ---------- */
$spTypes = [];    
$spTypeTr = [];   
$spLangCol = in_array(auth_lang(), ['en', 'bn', 'fr', 'es', 'ru'], true) ? auth_lang() : 'en';
try {
    $res = mysqli_query($conn, "SELECT * FROM scholarship_cards WHERE status='Active' ORDER BY sort_order ASC, id ASC");
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $en = trim((string)$r['title_en']);
        if ($en === '') continue;
        $spTypes[(int)$r['id']] = $en;
        $tr = trim((string)($r['title_' . $spLangCol] ?? ''));
        $spTypeTr[$en] = $tr !== '' ? $tr : $en;
    }
} catch (Throwable $e) {}
if (!$spTypes) { $spTypes = [0 => 'General Scholarship']; $spTypeTr['General Scholarship'] = 'General Scholarship'; }

$spSources = ['Salary / Job' => 'sp_src_1', 'Business' => 'sp_src_2', 'Agriculture' => 'sp_src_3', 'Remittance (abroad)' => 'sp_src_4', 'Pension / Allowance' => 'sp_src_5', 'Other' => 'sp_src_6'];
$spApplicant = ['student' => 'sp_type_student', 'international' => 'sp_type_intl', 'other' => 'sp_type_other'];

$spCurrencies = [
    'USD' => 1, 'EUR' => 1.08, 'GBP' => 1.27, 'CAD' => 0.73, 'AUD' => 0.66, 'CHF' => 1.13, 'JPY' => 0.0067, 'CNY' => 0.14,
    'KRW' => 0.00075, 'INR' => 0.012, 'PKR' => 0.0036, 'NPR' => 0.0075, 'LKR' => 0.0033, 'BDT' => 0.0083, 'MYR' => 0.21,
    'SGD' => 0.74, 'IDR' => 0.000064, 'PHP' => 0.018, 'THB' => 0.028, 'VND' => 0.00004, 'AED' => 0.27, 'SAR' => 0.27, 'RUB' => 0.011,
];

$spFields = ['full_name', 'email', 'applicant_type', 'student_ref', 'phone', 'dob', 'gender', 'country', 'citizenship', 'college', 'gpa',
             'scholarship_type', 'currency', 'family_income', 'income_source', 'family_members', 'dependents', 'monthly_expense',
             'assets', 'has_loan', 'loan_details', 'reason'];

/* Need score 0-100: lower income per family member */
function sp_need_score($income, $currencyRate, $members, $dependents, $hasLoan) {
    $pc = ($members > 0 ? $income / $members : $income) * $currencyRate;  
    $s = $pc <= 25 ? 90 : ($pc <= 50 ? 70 : ($pc <= 85 ? 50 : ($pc <= 125 ? 30 : ($pc <= 210 ? 15 : 5))));
    $s += min(10, $dependents * 2);
    if ($hasLoan) $s += 5;
    return (int)min(100, $s);
}

/* The logged-in student's account decides name, email, type and Student ID. */
function sp_apply_student(array $o, $student) {
    if (!$student) return $o;
    $o['full_name'] = (string)$student['full_name'];
    $o['email'] = (string)$student['email'];
    $o['applicant_type'] = 'student';
    $o['student_ref'] = (string)$student['student_id'];
    return $o;
}

/* Errors of a filled form ([] = fine). */
function sp_validate(array $o, array $types, array $sources, array $applicant, array $currencies) {
    $len = function ($s) { return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s); };
    $e = [];
    if ($o['full_name'] === '' || $len($o['full_name']) > 150) $e[] = sp('sp_e_name');
    if (!filter_var($o['email'], FILTER_VALIDATE_EMAIL) || $len($o['email']) > 150) $e[] = sp('sp_e_email');
    if (!isset($applicant[$o['applicant_type']])) $e[] = sp('sp_e_atype');
    if (($o['applicant_type'] === 'student' && $o['student_ref'] === '') || $len($o['student_ref']) > 60) $e[] = sp('sp_e_ref');
    if ($o['phone'] === '' || $len($o['phone']) > 30) $e[] = sp('sp_e_phone');
    $d = DateTime::createFromFormat('Y-m-d', $o['dob']);
    if (!$d || $d->format('Y-m-d') !== $o['dob'] || $d > new DateTime('-14 years')) $e[] = sp('sp_e_dob');
    if (!in_array($o['gender'], ['Male', 'Female', 'Other'], true)) $e[] = sp('sp_e_gender');
    if ($o['country'] === '' || $len($o['country']) > 100) $e[] = sp('sp_e_country');
    if ($o['citizenship'] === '' || $len($o['citizenship']) > 100) $e[] = sp('sp_e_citizen');
    if ($o['college'] === '' || $len($o['college']) > 190) $e[] = sp('sp_e_college');
    if (!is_numeric($o['gpa']) || (float)$o['gpa'] < 0 || (float)$o['gpa'] > 5) $e[] = sp('sp_e_gpa');
    if (!in_array($o['scholarship_type'], $types, true)) $e[] = sp('sp_e_type');
    if (!isset($currencies[$o['currency']])) $e[] = sp('sp_e_currency');
    if (!is_numeric($o['family_income']) || (float)$o['family_income'] < 0 || (float)$o['family_income'] > 999999999) $e[] = sp('sp_e_income');
    if (!isset($sources[$o['income_source']])) $e[] = sp('sp_e_source');
    $mem = (int)$o['family_members']; $dep = (int)$o['dependents'];
    if ($mem < 1 || $mem > 30) $e[] = sp('sp_e_members');
    if ($dep < 0 || $dep > $mem) $e[] = sp('sp_e_dep');
    if (!is_numeric($o['monthly_expense']) || (float)$o['monthly_expense'] < 0 || (float)$o['monthly_expense'] > 999999999) $e[] = sp('sp_e_expense');
    if ($len($o['assets']) > 1000 || $len($o['loan_details']) > 1000) $e[] = sp('sp_e_long');
    if ($o['has_loan'] === '1' && $o['loan_details'] === '') $e[] = sp('sp_e_loan');
    if ($len($o['reason']) < 50 || $len($o['reason']) > 2000) $e[] = sp('sp_e_reason');
    return $e;
}

/* An application of this email that is still open (new, review) or approved. */
function sp_has_active($conn, $email) {
    $st = mysqli_prepare($conn, "SELECT id FROM scholarship_applications WHERE email=? AND status IN ('new','review','approved') LIMIT 1");
    mysqli_stmt_bind_param($st, "s", $email);
    mysqli_stmt_execute($st);
    $has = (bool)mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);
    return $has;
}

/* Save a verified application; returns the reference number or ''. */
function sp_save($conn, array $o, array $currencies) {
    $parts  = preg_split('/\s+/', trim($o['full_name']));
    $last   = count($parts) > 1 ? array_pop($parts) : '';
    $first  = implode(' ', $parts);
    $income = (float)$o['family_income'];
    $mem    = (int)$o['family_members'];
    $dep    = (int)$o['dependents'];
    $loan   = $o['has_loan'] === '1' ? 1 : 0;
    $score  = sp_need_score($income, $currencies[$o['currency']] ?? 1, $mem, $dep, $loan);
    $gpa    = number_format((float)$o['gpa'], 2, '.', '');
    $exp    = (float)$o['monthly_expense'];
    $ip     = auth_ip();
    $ver    = 1;
    $st = mysqli_prepare($conn, "INSERT INTO scholarship_applications
        (applicant_type, student_ref, first_name, last_name, email, phone, dob, gender, country, citizenship, college, gpa,
         scholarship_type, currency, family_income, income_source, family_members, dependents, monthly_expense,
         assets, has_loan, loan_details, reason, need_score, ip_address, email_verified)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    mysqli_stmt_bind_param($st, "ssssssssssssssdsiidsissisi",
        $o['applicant_type'], $o['student_ref'], $first, $last, $o['email'], $o['phone'], $o['dob'], $o['gender'],
        $o['country'], $o['citizenship'], $o['college'], $gpa, $o['scholarship_type'], $o['currency'],
        $income, $o['income_source'], $mem, $dep, $exp, $o['assets'], $loan, $o['loan_details'],
        $o['reason'], $score, $ip, $ver);
    $ok = mysqli_stmt_execute($st);
    $id = (int)mysqli_insert_id($conn);
    mysqli_stmt_close($st);
    if (!$ok || $id <= 0) return '';
    $ref = sprintf('SCH-%s-%05d', date('Y'), $id);
    $st = mysqli_prepare($conn, "UPDATE scholarship_applications SET ref_no=? WHERE id=?");
    mysqli_stmt_bind_param($st, "si", $ref, $id);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    return $ref;
}

/* Saved -> confirmation email with the reference number, then the "done" view. */
function sp_finish($ref, array $o, array $typeTr) {
    $sch = $typeTr[$o['scholarship_type']] ?? $o['scholarship_type'];
    @mail_send($o['email'], $o['full_name'], sp('sp_conf_subject', ['ref' => $ref]),
        sp('sp_conf_body', ['name' => $o['full_name'], 'ref' => $ref, 'scholarship' => $sch]));
    unset($_SESSION['sp_pending']);
    $_SESSION['sp_done'] = ['ref' => $ref, 'email' => $o['email']];
    header('Location: scholarship-portal.php?done=1');
    exit();
}

/* Text for an OTP result. */
function sp_otp_msg($res, $wait = 0) {
    if ($res === 'wait') return sp('sp_e_wait', ['s' => (int)$wait]);
    if ($res === 'too_many') return sp('sp_e_toomany');
    return sp('sp_e_mail');
}

/* ---------- state ---------- */
$spOld = array_fill_keys($spFields, '');
$spOld['currency'] = 'USD';
$spOld['has_loan'] = '0';
$cardId = (int)($_GET['card'] ?? 0);
$spOld['scholarship_type'] = $spTypes[$cardId] ?? reset($spTypes);
if ($spStudent) {
    $spOld = sp_apply_student($spOld, $spStudent);
    $spOld['phone'] = (string)$spStudent['phone'];
    $spOld['college'] = 'Nexora University';
}

$spErrors = [];
$spInfo = '';
$spView = 'form';                       // form | otp | done
$spPending = $_SESSION['sp_pending'] ?? null;
$spStatusRow = null;
$spStatusErr = '';
$spStatusIn = ['email' => '', 'ref' => ''];

if (isset($_GET['step']) && $_GET['step'] === 'verify' && $spPending) $spView = 'otp';
if (isset($_GET['done']) && !empty($_SESSION['sp_done'])) $spView = 'done';

/* ---------- actions ---------- */
if ($spSchemaOk && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    if (!auth_csrf_ok()) {
        $spErrors[] = sp('sp_e_csrf');
        if ($act === 'verify' || $act === 'resend') $spView = $spPending ? 'otp' : 'form';
    } elseif ($act === 'submit') {
        foreach ($spFields as $f) $spOld[$f] = trim((string)($_POST[$f] ?? ''));
        $spOld = sp_apply_student($spOld, $spStudent);
        if ($spOld['has_loan'] !== '1') $spOld['has_loan'] = '0';
        if ($spOld['has_loan'] === '0') $spOld['loan_details'] = '';
        $isBot = trim((string)($_POST['website'] ?? '')) !== '';

        $spErrors = sp_validate($spOld, $spTypes, $spSources, $spApplicant, $spCurrencies);
        if (empty($_POST['declare'])) $spErrors[] = sp('sp_e_declare');
        if (!$spErrors) {
            try {
                if (sp_has_active($conn, $spOld['email'])) $spErrors[] = sp('sp_e_dup');
            } catch (Throwable $e) { error_log('[scholarship-portal] ' . $e->getMessage()); $spErrors[] = sp('sp_e_fail'); }
        }
        if (!$spErrors && !$isBot) {
            try {
                if ($spStudent) {
                    /* The student account email was verified at registration: no code needed. */
                    $ref = sp_save($conn, $spOld, $spCurrencies);
                    if ($ref !== '') sp_finish($ref, $spOld, $spTypeTr);
                    $spErrors[] = sp('sp_e_fail');
                } else {
                    $_SESSION['sp_pending'] = $spOld;
                    $wait = 0;
                    $res = auth_otp_issue($conn, 'scholarship', $spOld['email'], $spOld['full_name'], 'scholarship_portal', $wait);
                    if ($res === 'ok' || $res === 'wait') {
                        /* 'wait': a code was sent less than a minute ago, it still works. */
                        header('Location: scholarship-portal.php?step=verify');
                        exit();
                    }
                    $spErrors[] = sp_otp_msg($res, $wait);
                }
            } catch (Throwable $e) {
                error_log('[scholarship-portal] ' . $e->getMessage());
                $spErrors[] = sp('sp_e_fail');
            }
        }
    } elseif ($act === 'verify' || $act === 'resend' || $act === 'edit') {
        if (!$spPending) {
            $spErrors[] = sp('sp_e_session');
        } elseif ($act === 'edit') {
            $spOld = array_merge($spOld, $spPending);
        } elseif ($act === 'resend') {
            $spView = 'otp';
            try {
                $wait = 0;
                $res = auth_otp_issue($conn, 'scholarship', $spPending['email'], $spPending['full_name'], 'scholarship_portal', $wait);
                if ($res === 'ok') $spInfo = sp('sp_otp_sent'); else $spErrors[] = sp_otp_msg($res, $wait);
            } catch (Throwable $e) { error_log('[scholarship-portal] ' . $e->getMessage()); $spErrors[] = sp('sp_e_mail'); }
        } else {
            $spView = 'otp';
            try {
                $v = auth_otp_verify($conn, 'scholarship', $spPending['email'], (string)($_POST['code'] ?? ''));
                if ($v['ok']) {
                    if (sp_has_active($conn, $spPending['email'])) {
                        unset($_SESSION['sp_pending']);
                        $spView = 'form';
                        $spErrors[] = sp('sp_e_dup');
                    } else {
                        $ref = sp_save($conn, $spPending, $spCurrencies);
                        if ($ref !== '') sp_finish($ref, $spPending, $spTypeTr);
                        $spErrors[] = sp('sp_e_fail');
                    }
                } else {
                    $map = ['format' => 'sp_e_code_format', 'expired' => 'sp_e_code_expired', 'locked' => 'sp_e_code_locked', 'invalid' => 'sp_e_code_invalid'];
                    $spErrors[] = sp($map[$v['error']] ?? 'sp_e_code_format', ['left' => (int)($v['left'] ?? 0)]);
                }
            } catch (Throwable $e) { error_log('[scholarship-portal] ' . $e->getMessage()); $spErrors[] = sp('sp_e_fail'); }
        }
    } elseif ($act === 'status') {
        $spStatusIn['email'] = trim((string)($_POST['st_email'] ?? ''));
        $spStatusIn['ref'] = strtoupper(trim((string)($_POST['st_ref'] ?? '')));
        try {
            $st = mysqli_prepare($conn, "SELECT ref_no, status, scholarship_type, applied_at, approved_percent FROM scholarship_applications WHERE email=? AND ref_no=? LIMIT 1");
            mysqli_stmt_bind_param($st, "ss", $spStatusIn['email'], $spStatusIn['ref']);
            mysqli_stmt_execute($st);
            $spStatusRow = mysqli_fetch_assoc(mysqli_stmt_get_result($st)) ?: null;
            mysqli_stmt_close($st);
        } catch (Throwable $e) { error_log('[scholarship-portal] ' . $e->getMessage()); }
        if (!$spStatusRow) $spStatusErr = sp('sp_status_nf');
        if ($spPending && isset($_GET['step'])) $spView = 'otp';
    }
}

$spDone = $spView === 'done' ? $_SESSION['sp_done'] : null;
$spStatusLabel = ['new' => sp('sp_st_new'), 'review' => sp('sp_st_review'), 'approved' => sp('sp_st_approved'), 'rejected' => sp('sp_st_rejected')];
$spStep = $spView === 'otp' ? 2 : ($spView === 'done' ? 3 : 1);   // 1 form, 2 email code, 3 review, 4 decision
$spMask = $spPending ? auth_mask_email($spPending['email']) : '';
?>

<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en'; ?>">

<head>
   <meta charset="UTF-8">
   <meta name="viewport" content="width=device-width, initial-scale=1.0">
   <title><?= spe('sp_title') ?> | Nexora University</title>
   <link rel="shortcut icon" type="image/x-icon" href="assets/images/fav.png">
   <!-- animate css -->
   <link rel="stylesheet" href="assets/css/plugins/animate.min.css">
   <!-- fontawesome 6.4.2 -->
   <link rel="stylesheet" href="assets/css/plugins/fontawesome.min.css">
   <!-- Reacthemes Icon Css -->
   <link rel="stylesheet" href="assets/fonts/css/rt_icon.css">
   <!-- bootstrap min css -->
   <link rel="stylesheet" href="assets/css/vendor/bootstrap.min.css">
   <!-- swiper Css 10.2.0 -->
   <link rel="stylesheet" href="assets/css/plugins/swiper.min.css">
   <!-- Bootstrap 5.0.2 -->
   <link rel="stylesheet" href="assets/css/vendor/magnific-popup.css">
   <!-- metismenu scss -->
   <link rel="stylesheet" href="assets/css/vendor/metismenu.css">
   <!-- nice select js -->
   <link rel="stylesheet" href="assets/css/plugins/nice-select.css">
   <link rel="stylesheet" href="assets/css/plugins/jquery-ui.css">
   <!-- custom style css -->
   <link rel="stylesheet" href="assets/css/style.css">
   <link rel="stylesheet" href="assets/css/auth-pages.css">

   <style>
   /* =========================
      NAV + HEADER FIX
   ========================= */
   .header__wrapper {
       align-items: center;
   }

   .navigation__menu > ul {
       display: flex;
       align-items: center;
       flex-wrap: nowrap;
       gap: 50px;
   }

   .navigation__menu--item__link {
       white-space: nowrap;
       font-size: 15px;
   }

   .translate__lang ul li a {
       white-space: nowrap;
   }

   /* =========================
      SUBMENU BASE STYLE
   ========================= */
   .navigation__menu,
   .navigation__menu > ul,
   .navigation__menu > ul > li,
   .submenu.sub__style li {
       position: relative;
   }

   .submenu.sub__style {
       min-width: 260px;
       width: max-content;
       white-space: nowrap;
       background: #fff !important;
       z-index: 9999;
       padding: 14px 0;
       box-shadow: none !important;
   }

   .submenu.sub__style li {
       min-width: 100%;
       background: #fff !important;
   }

   .submenu.sub__style li a {
       display: flex;
       align-items: center;
       justify-content: space-between;
       gap: 16px;
       white-space: nowrap;
       background: transparent !important;
       box-shadow: none !important;
       text-shadow: none !important;
       filter: none !important;
   }

   /* =========================
      LEVEL POSITIONING
   ========================= */
   .navigation__menu > ul > li > .submenu.sub__style {
       position: absolute;
       top: 100%;
       left: 0;
   }

   .submenu.sub__style li > .submenu.sub__style {
       position: absolute;
       left: 100%;
       top: -2px;
   }

   .submenu.sub__style li > .submenu.sub__style li > .submenu.sub__style {
       left: 100%;
       top: -2px;
   }

   /* =========================
      REMOVE THEME EXTRA EFFECT
   ========================= */
   .submenu.sub__style::before,
   .submenu.sub__style::after,
   .submenu.sub__style li::before,
   .submenu.sub__style li::after,
   .submenu.sub__style li a::before {
       display: none !important;
       content: none !important;
       box-shadow: none !important;
   }

   /* =========================
      NO HOVER SHADOW / NO GREY BLOCK
   ========================= */
   .submenu.sub__style li:hover > a {
       background: transparent !important;
       box-shadow: none !important;
   }

   /* =========================
      CLEAN UNDERLINE ANIMATION
   ========================= */
   .submenu.sub__style li > a {
       position: relative;
       padding-bottom: 6px;
   }

   .submenu.sub__style li > a::after {
       content: "";
       position: absolute;
       left: 0;
       bottom: 2px;
       width: 0;
       height: 1px;
       background: #e7b7c1;
       transition: width 0.25s ease;
       box-shadow: none !important;
   }

   .submenu.sub__style li:hover > a::after,
   .submenu.sub__style li.active > a::after,
   .submenu.sub__style li.current > a::after {
       width: 100%;
   }

   .program-event .rts-theme-btn {
       display: inline-flex;
       align-items: center;
       gap: 8px;

       background: #fff;
       padding: 12px 18px;
       border-radius: 4px;

       transform: none !important;
   }

   .program-event .rts-theme-btn * {
       transform: none !important;
   }

       .sp .ax-shell {
     max-width: 1180px;
     grid-template-columns: 4fr 8fr;
   }

   @media (max-width: 860px) {
     .sp .ax-shell {
       grid-template-columns: 1fr;
     }
   }

   /* the site theme styles plain text inputs; these rules win over it so every field shows a box */
   .ax.sp .ax-field input.ax-input,
   .ax.sp .ax-field select.ax-input,
   .ax.sp .ax-field textarea.ax-input {
     display: block !important;
     width: 100% !important;
     height: 50px !important;
     margin: 0 !important;
     padding: 0 16px !important;
     border: 1.5px solid var(--ax-line) !important;
     border-radius: 12px !important;
     background: #fff !important;
     box-shadow: none !important;
     color: var(--ax-ink) !important;
     font-size: 15px !important;
     line-height: normal !important;
   }

   .ax.sp .ax-field textarea.ax-input {
     height: auto !important;
     min-height: 96px;
     padding: 12px 16px !important;
   }

   .ax.sp .ax-field input.ax-input[readonly] {
     background: #f6f7fa !important;
     color: #6b7280 !important;
   }

   .ax.sp .ax-field input.ax-input:focus,
   .ax.sp .ax-field select.ax-input:focus,
   .ax.sp .ax-field textarea.ax-input:focus {
     border-color: var(--ax-primary) !important;
     box-shadow: 0 0 0 4px rgba(139, 21, 56, .12) !important;
     outline: 0;
   }

   .ax.sp .ax-field label {
     display: block;
     margin-bottom: 7px;
   }

   .sp .ax-input.ta {
     height: auto;
     min-height: 96px;
     padding: 12px 16px;
     resize: vertical;
     font-family: inherit;
   }

   .sp select.ax-input {
     appearance: auto;
   }

   .sp .ax-input[readonly] {
     background: #f6f7fa;
     color: #6b7280;
   }

   .sp-sec {
     grid-column: 1 / -1;
     display: flex;
     align-items: center;
     gap: 10px;
     margin: 8px 0 16px;
     padding-bottom: 10px;
     border-bottom: 1px solid var(--ax-line);
     font-size: 15px;
     font-weight: 800;
     color: var(--ax-primary);
   }

   .sp-sec i {
     width: 30px;
     height: 30px;
     border-radius: 8px;
     display: grid;
     place-items: center;
     background: var(--ax-soft);
     font-size: 13px;
   }

   .sp-hint {
     font-size: 12.5px;
     color: var(--ax-muted);
     margin-top: 6px;
   }

   .sp-who {
     display: flex;
     gap: 14px;
     align-items: center;
     padding: 14px 16px;
     border: 1.5px solid var(--ax-line);
     border-radius: 12px;
     margin-bottom: 22px;
   }

   .sp-who .av {
     width: 46px;
     height: 46px;
     border-radius: 50%;
     background: var(--ax-primary);
     color: #fff;
     display: grid;
     place-items: center;
     font-weight: 800;
     font-size: 17px;
     flex: 0 0 46px;
   }

   .sp-who b {
     display: block;
     color: var(--ax-ink);
   }

   .sp-who span {
     font-size: 13px;
     color: var(--ax-muted);
   }

   .sp-tag {
     margin-left: auto;
     padding: 4px 12px;
     border-radius: 999px;
     background: var(--ax-soft);
     color: var(--ax-primary);
     font-size: 12px;
     font-weight: 800;
     white-space: nowrap;
   }

   .sp-check {
     display: flex;
     gap: 10px;
     align-items: flex-start;
     font-size: 14px;
     line-height: 1.5;
     margin: 6px 0 22px;
   }

   .sp-check input {
     margin-top: 4px;
     width: 18px;
     height: 18px;
     accent-color: var(--ax-primary);
     flex: 0 0 18px;
   }

   .sp-status {
     border: 1.5px solid var(--ax-line);
     border-radius: 14px;
     padding: 22px;
     margin-bottom: 22px;
   }

   .sp-status h4 {
     margin: 0 0 6px;
     font-size: 18px;
   }

   .sp-pill {
     display: inline-block;
     padding: 5px 14px;
     border-radius: 999px;
     font-size: 13px;
     font-weight: 800;
   }

   .sp-pill.new {
     background: #dbeafe;
     color: #1d4ed8;
   }

   .sp-pill.review {
     background: #fef3c7;
     color: #b45309;
   }

   .sp-pill.approved {
     background: #dcfce7;
     color: #15803d;
   }

   .sp-pill.rejected {
     background: #fee2e2;
     color: #b91c1c;
   }

   .sp-login {
     display: grid;
     grid-template-columns: 1fr 1fr;
     gap: 16px;
     margin-top: 8px;
   }

   @media (max-width: 575px) {
     .sp-login {
       grid-template-columns: 1fr;
     }
   }

   .sp-login a {
     display: block;
     padding: 22px;
     border: 1.5px solid var(--ax-line);
     border-radius: 14px;
     text-decoration: none !important;
     color: var(--ax-ink);
     transition: .2s;
   }

   .sp-login a:hover {
     border-color: var(--ax-primary);
     box-shadow: 0 10px 24px rgba(139, 21, 56, .12);
   }

   .sp-login i.big {
     font-size: 26px;
     color: var(--ax-primary);
     margin-bottom: 10px;
     display: block;
   }

   .sp-login b {
     display: block;
     font-size: 16px;
     margin-bottom: 4px;
   }

   .sp-login span {
     font-size: 13.5px;
     color: var(--ax-muted);
   }

   .sp-cur {
     font-weight: 700;
     color: var(--ax-primary);
     font-size: 12px;
     margin-left: 4px;
   }

   .sp-done {
     text-align: center;
     padding: 10px 0 6px;
   }

   .sp-done-tick {
     width: 74px;
     height: 74px;
     border-radius: 50%;
     background: #e8f6ee;
     color: #1f7a4d;
     display: grid;
     place-items: center;
     font-size: 30px;
     margin: 0 auto 16px;
   }

   .sp-done h3 {
     margin-bottom: 6px;
   }

   .sp-ref {
     display: inline-block;
     font-size: 22px;
     font-weight: 800;
     letter-spacing: .06em;
     padding: 12px 22px;
     border-radius: 12px;
     background: var(--ax-soft);
     color: var(--ax-primary);
     margin: 4px 0 14px;
   }

   .sp-done .sp-hint {
     max-width: 460px;
     margin: 0 auto 22px;
   }

   .ax.sp .ax-field input.sp-code {
     font-size: 26px !important;
     letter-spacing: .5em;
     text-align: center;
     height: 60px !important;
     max-width: 280px;
   }

   .sp-code-field {
     margin-bottom: 18px;
   }

   .sp-otp-links {
     display: flex;
     gap: 22px;
     flex-wrap: wrap;
     margin-top: 18px;
   }

   .sp-otp-links form {
     margin: 0;
   }

   .sp-link {
     border: 0;
     background: none;
     padding: 0;
     color: var(--ax-primary);
     font-weight: 700;
     cursor: pointer;
     font-size: 14px;
   }

   .sp-link:hover {
     text-decoration: underline;
   }

   .sp-status {
     margin-top: 34px;
   }

   .sp-status h4 i {
     color: var(--ax-primary);
     margin-right: 6px;
   }

   .sp-status-form {
     display: grid;
     grid-template-columns: 1fr 1fr auto;
     gap: 16px;
     align-items: end;
   }

   .ax.sp .sp-status-form .ax-field {
     margin: 0 !important;
   }

   .ax.sp .sp-status-form .ax-btn {
     height: 50px !important;
     min-height: 50px;
     margin: 0 !important;
     padding: 0 26px !important;
     border-radius: 12px !important;
     white-space: nowrap;
     display: inline-flex;
     align-items: center;
     justify-content: center;
     font-size: 15px;
     line-height: 1;
     box-shadow: none !important;
     transform: none !important;
   }

   @media (max-width: 767px) {
     .ax.sp .sp-status-form .ax-btn {
       width: 100%;
     }
   }

   @media (max-width: 767px) {
     .sp-status-form {
       grid-template-columns: 1fr;
     }
   }

   .sp-result {
     display: flex;
     justify-content: space-between;
     align-items: center;
     gap: 14px;
     flex-wrap: wrap;
     padding: 14px 16px;
     border-radius: 12px;
     background: #fafbfd;
     border: 1px solid var(--ax-line);
     margin-bottom: 12px;
   }

   .sp-result b {
     display: block;
     letter-spacing: .04em;
   }

   .sp-result span:not(.sp-pill) {
     font-size: 13px;
     color: var(--ax-muted);
   }

   #loanBox[hidden] {
     display: none !important;
   }

   /* The theme hides plain checkboxes; the declaration box must always be visible. */
   .ax.sp .sp-check {
     display: flex !important;
     align-items: flex-start;
     gap: 12px;
     cursor: pointer;
     padding: 14px 16px;
     border: 1.5px solid var(--ax-line);
     border-radius: 12px;
     background: #fafbfd;
   }

   .ax.sp .sp-check:has(input:checked) {
     border-color: var(--ax-primary);
     background: var(--ax-soft);
   }

   .ax.sp .sp-check input[type=checkbox] {
     display: inline-block !important;
     position: static !important;
     opacity: 1 !important;
     visibility: visible !important;
     -webkit-appearance: checkbox !important;
     appearance: checkbox !important;
     width: 20px !important;
     height: 20px !important;
     min-width: 20px;
     margin: 2px 0 0 !important;
     padding: 0 !important;
     accent-color: var(--ax-primary);
     cursor: pointer;
     flex: 0 0 20px;
   }

   .ax.sp .sp-check input[type=checkbox]::before,
   .ax.sp .sp-check input[type=checkbox]::after {
     display: none !important;
     content: none !important;
   }

   .ax.sp .sp-check span {
     color: var(--ax-ink);
   }

   /* Left panel: light abstract vector design instead of the solid red block */
   .ax.sp .ax-side {
     position: relative;
     overflow: hidden;
     isolation: isolate;
     background: linear-gradient(160deg, #fffaf5 0%, #fbf0f2 55%, #f7ead9 100%) !important;
     color: #2a1a1f !important;
     border: 1px solid #f0e2e5;
   }

   .ax.sp .ax-side::before,
   .ax.sp .ax-side::after {
     display: none !important;
     content: none !important;
   }

   .ax.sp .ax-side {
     background-image: linear-gradient(160deg, #fffaf5 0%, #fbf0f2 55%, #f7ead9 100%) !important;
   }

   .ax.sp .ax-side > *:not(.sp-deco) {
     position: relative;
     z-index: 1;
   }

   .sp-deco {
     position: absolute;
     inset: 0;
     z-index: 0;
     pointer-events: none;
   }

   .sp-deco svg {
     width: 100%;
     height: 100%;
     display: block;
   }

   .ax.sp .ax-side h2 {
     color: #1f1418 !important;
   }

   .ax.sp .ax-side p {
     color: #5b4a50 !important;
   }

   .ax.sp .ax-side-icon {
     background: linear-gradient(135deg, #890c25, #c23a55) !important;
     color: #fff !important;
     box-shadow: 0 10px 24px rgba(137, 12, 37, .25);
   }

   .ax.sp .ax-steps li,
   .ax.sp .ax-steps li span {
     color: #6b5a60 !important;
   }

   .ax.sp .ax-steps li .n {
     background: #fff !important;
     border: 1.5px solid #e3c9cf !important;
     color: #890c25 !important;
   }

   .ax.sp .ax-steps li.active,
   .ax.sp .ax-steps li.active span {
     color: #1f1418 !important;
     font-weight: 700;
   }

   .ax.sp .ax-steps li.active .n {
     background: #890c25 !important;
     border-color: #890c25 !important;
     color: #fff !important;
     box-shadow: 0 0 0 5px rgba(137, 12, 37, .12);
   }

   .ax.sp .ax-steps li.done .n {
     background: #e8f6ee !important;
     border-color: #9fd6b6 !important;
     color: #1f7a4d !important;
   }

   .ax.sp .ax-note {
     background: rgba(255, 255, 255, .75) !important;
     border: 1px solid #ecd9dd !important;
     color: #4a3a40 !important;
     backdrop-filter: blur(4px);
   }

   .ax.sp .ax-note i {
     color: #890c25 !important;
   }
   </style>
</head>

<body>
    <!-- =========================
         HEADER START
    ========================== -->
    <header class="header v__5 header__sticky">
        <div class="container-fluid">
            <div class="row">
                <div class="col-xl-12">
                    <div class="header__wrapper">

                        <!-- Logo -->
                        <div class="header__logo">
                            <a class="header__logo--link" href="index.php">
                                <img src="assets/images/logo/logo-color.png" alt="nexora" style="width: 160px; height: 90px;">                            
                            </a>
                        </div>

                        <!-- Main Menu -->
                        <div class="header__menu">
                            <div class="navigation">
                                <nav class="navigation__menu">
                                    <ul>
                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="index.php">
                                                <?= $lang['home']; ?>
                                            </a>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['about']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="about.php"><?= $lang['about_university']; ?></a></li>
                                                <li><a href="athletics.php"><?= $lang['athletics']; ?></a></li>

                                                <li class="has-child has-arrow">
                                                    <a href="javascript:void(0);"><?= $lang['faculty']; ?></a>
                                                    <ul class="submenu sub__style">
                                                        <li>
                                                            <a class="mobile-menu-link" href="faculty-members.php">
                                                                <?= $lang['faculty_members']; ?>
                                                            </a>
                                                        </li>

                                                        <li class="has-child has-arrow">
                                                            <a href="javascript:void(0);"><?= $lang['departments']; ?></a>
                                                            <ul class="submenu sub__style">
                                                                <li><a class="mobile-menu-link" href="department-cse.php"><?= $lang['cse']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-swe.php"><?= $lang['swe']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-ds.php"><?= $lang['ds']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-eee.php"><?= $lang['eee']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-bba.php"><?= $lang['bba']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-economics.php"><?= $lang['economics']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-english.php"><?= $lang['english']; ?></a></li>
                                                                <li><a class="mobile-menu-link" href="department-law.php"><?= $lang['law']; ?></a></li>
                                                            </ul>
                                                        </li>
                                                    </ul>
                                                </li>

                                                <li><a href="staff.php"><?= $lang['staff']; ?></a></li>
                                                <li><a href="research.php"><?= $lang['research']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['academics']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="academic-overview.php"><?= $lang['academic_overview']; ?></a></li>
                                                <li><a href="admission.php"><?= $lang['admission']; ?></a></li>

                                                <li class="has-child has-arrow">
                                                    <a href="javascript:void(0);"><?= $lang['programs']; ?></a>
                                                    <ul class="submenu sub__style">
                                                        <li><a href="undergraduate-programs.php"><?= $lang['undergraduate']; ?></a></li>
                                                        <li><a href="graduate-programs.php"><?= $lang['graduate']; ?></a></li>
                                                    </ul>
                                                </li>

                                                <li><a href="academic-area.php"><?= $lang['academic_areas']; ?></a></li>
                                                <li><a href="tuition-fee.php"><?= $lang['tuition_fee']; ?></a></li>
                                                <li><a href="scholarship.php"><?= $lang['scholarship']; ?></a></li>
                                                <li><a href="campus-life.php"><?= $lang['campus_life']; ?></a></li>
                                                <li><a href="alumni.php"><?= $lang['alumni']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['result']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="result-undergraduate.php"><?= $lang['undergraduate']; ?></a></li>
                                                <li><a href="result-graduate.php"><?= $lang['graduate']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item has-child has-arrow">
                                            <a class="navigation__menu--item__link" href="javascript:void(0);"><?= $lang['events']; ?></a>
                                            <ul class="submenu sub__style">
                                                <li><a href="event.php"><?= $lang['all_events']; ?></a></li>
                                                <li><a href="upcoming-events.php"><?= $lang['upcoming_events']; ?></a></li>
                                            </ul>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="blog.php"><?= $lang['blog']; ?></a>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="contact.php"><?= $lang['contact']; ?></a>
                                        </li>

                                        <li class="navigation__menu--item">
                                            <a class="navigation__menu--item__link" href="login.php"><?= $lang['login']; ?></a>
                                        </li>
                                    </ul>
                                </nav>
                            </div>
                        </div>

                        <!-- Header Right -->
                        <div class="header__right">
                            <div class="header__right--item">
                                <div class="lang__trigger" id="langSwitcher">
                                    <span class="selected__lang" id="currentLang">English</span>
                                    <i class="fa-light fa-globe"></i>

                                    <div class="translate__lang">
                                        <ul> 
                                            <li><a href="#" onclick="changeLanguage('en')">English</a></li>
                                            <li><a href="#" onclick="changeLanguage('bn')">Bengali</a></li>
                                            <li><a href="#" onclick="changeLanguage('fr')">French</a></li>
                                            <li><a href="#" onclick="changeLanguage('es')">Spanish</a></li>
                                            <li><a href="#" onclick="changeLanguage('ru')">Russian</a></li> 
                                        </ul>
                                    </div>
                                </div>

                                <div class="search__trigger" id="search-btn">
                                    <i class="fa-sharp fa-light fa-magnifying-glass"></i>
                                </div>

                                <div class="menu__trigger" id="menu-btn">
                                    <img src="assets/images/icon/menu__bar-2.svg" alt="bar" />
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </header>
    <!-- =========================
         HEADER END
    ========================== -->


    <!-- BREADCRUMB AREA -->
    <?php require_once __DIR__ . '/includes/breadcrumb-banner.php'; ?>
    <?php bb_render($conn, 'scholarship'); ?>
    <!-- BREADCRUMB AREA END -->

    <!-- Scholarship Portal -->
<section class="ax sp">
    <div class="container">
        <div class="ax-shell">
            <aside class="ax-side">
                <div class="sp-deco" aria-hidden="true">
                    <svg viewBox="0 0 400 900" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <radialGradient id="spBlob" cx="50%" cy="50%" r="50%">
                                <stop offset="0%" stop-color="#d9879a" stop-opacity=".55" />
                                <stop offset="100%" stop-color="#d9879a" stop-opacity="0" />
                            </radialGradient>
                            <radialGradient id="spGold" cx="50%" cy="50%" r="50%">
                                <stop offset="0%" stop-color="#e9c99b" stop-opacity=".6" />
                                <stop offset="100%" stop-color="#e9c99b" stop-opacity="0" />
                            </radialGradient>
                            <pattern id="spDots" width="18" height="18" patternUnits="userSpaceOnUse">
                                <circle cx="2" cy="2" r="1.6" fill="#890c25" fill-opacity=".14" />
                            </pattern>
                        </defs>
                        <circle cx="40" cy="120" r="230" fill="url(#spBlob)" />
                        <circle cx="380" cy="820" r="260" fill="url(#spGold)" />
                        <rect x="250" y="560" width="190" height="190" rx="22" fill="#e7b9a6" fill-opacity=".28" transform="rotate(28 345 655)" />
                        <g fill="none" stroke="#c9a46a" stroke-opacity=".35">
                            <circle cx="350" cy="90" r="40" />
                            <circle cx="350" cy="90" r="75" />
                            <circle cx="350" cy="90" r="110" />
                            <circle cx="350" cy="90" r="145" />
                        </g>
                        <rect x="18" y="600" width="130" height="160" fill="url(#spDots)" />
                        <path d="M-20 470 C 80 420, 160 520, 260 470 S 420 430, 440 480" fill="none" stroke="#890c25" stroke-opacity=".12" stroke-width="2" />
                        <path d="M-20 500 C 80 450, 160 550, 260 500 S 420 460, 440 510" fill="none" stroke="#890c25" stroke-opacity=".08" stroke-width="2" />
                    </svg>
                </div>

                <div class="ax-side-icon"><i class="fa-solid fa-award"></i></div>
                <h2><?= spe('sp_title') ?></h2>
                <p><?= spe('sp_intro') ?></p>

                <ul class="ax-steps">
                    <?php
                    $spSteps = [sp('sp_step1'), sp('sp_step2'), sp('sp_step3'), sp('sp_step4')];
                    foreach ($spSteps as $i => $label):
                        $n   = $i + 1;
                        $cls = $n < $spStep ? 'done' : ($n === $spStep ? 'active' : '');
                    ?>
                        <li class="<?= $cls ?>">
                            <span class="n"><?= $cls === 'done' ? '<i class="fa-solid fa-check"></i>' : $n ?></span>
                            <span><?= ah($label) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="ax-note"><i class="fa-solid fa-shield-halved"></i><?= spe('sp_note') ?></div>
            </aside>

            <div class="ax-main">
                <?php if (!$spSchemaOk): ?>
                    <div class="ax-alert error">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <span><?= spe('sp_not_ready') ?></span>
                    </div>

                <?php elseif ($spView === 'done'): ?>
                    <div class="sp-done">
                        <div class="sp-done-tick"><i class="fa-solid fa-check"></i></div>
                        <h3><?= spe('sp_done_h') ?></h3>
                        <p class="ax-sub"><?= spe('sp_done_ref') ?></p>
                        <code class="sp-ref"><?= ah($spDone['ref']) ?></code>
                        <p class="sp-hint"><?= spe('sp_done_keep') ?></p>
                        <a class="ax-btn ax-btn-primary" href="scholarship.php">
                            <?= spe('sp_done_new') ?> <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>

                <?php elseif ($spView === 'otp'): ?>
                    <h3><?= spe('sp_otp_h') ?></h3>
                    <p class="ax-sub"><?= spe('sp_otp_sub', ['email' => $spMask]) ?></p>

                    <?php if ($spInfo !== ''): ?>
                        <div class="ax-alert success">
                            <i class="fa-solid fa-circle-check"></i>
                            <span><?= ah($spInfo) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($spErrors): ?>
                        <div class="ax-alert error">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            <span><?php foreach ($spErrors as $e) echo ah($e) . '<br>'; ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="scholarship-portal.php?step=verify" data-once>
                        <?= auth_csrf_field(); ?>
                        <input type="hidden" name="action" value="verify">
                        <div class="ax-field sp-code-field">
                            <label for="code"><?= spe('sp_otp_l') ?></label>
                            <input class="ax-input sp-code" type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" placeholder="______" required autofocus>
                        </div>
                        <button type="submit" class="ax-btn ax-btn-primary">
                            <?= spe('sp_otp_btn') ?> <i class="fa-solid fa-arrow-right"></i>
                        </button>
                    </form>

                    <div class="sp-otp-links">
                        <form method="POST" action="scholarship-portal.php?step=verify">
                            <?= auth_csrf_field(); ?>
                            <input type="hidden" name="action" value="resend">
                            <button type="submit" class="sp-link">
                                <i class="fa-solid fa-rotate-right"></i> <?= spe('sp_otp_resend') ?>
                            </button>
                        </form>
                        <form method="POST" action="scholarship-portal.php">
                            <?= auth_csrf_field(); ?>
                            <input type="hidden" name="action" value="edit">
                            <button type="submit" class="sp-link">
                                <i class="fa-solid fa-pen"></i> <?= spe('sp_otp_edit') ?>
                            </button>
                        </form>
                    </div>

                <?php else: ?>
                    <h3><?= spe('sp_form_h') ?></h3>
                    <p class="ax-sub"><?= spe('sp_form_sub') ?></p>

                    <?php if ($spStudent): ?>
                        <div class="sp-who">
                            <div class="av"><?= ah(strtoupper(mb_substr($spStudent['full_name'], 0, 1))) ?></div>
                            <div>
                                <b><?= ah($spStudent['full_name']) ?></b>
                                <span><?= spe('sp_logged_as') ?></span>
                            </div>
                            <div class="sp-tag"><?= spe('sp_student_b') ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if ($spErrors): ?>
                        <div class="ax-alert error">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            <span><?php foreach ($spErrors as $e) echo ah($e) . '<br>'; ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="scholarship-portal.php" data-once>
                        <?= auth_csrf_field(); ?>
                        <input type="hidden" name="action" value="submit">
                        <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
                            <input type="text" name="website" value="" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="ax-grid">
                            <div class="sp-sec"><i class="fa-solid fa-user"></i> <?= spe('sp_sec_personal') ?></div>

                            <div class="ax-field">
                                <label for="full_name"><?= spe('sp_l_name') ?></label>
                                <input class="ax-input" type="text" id="full_name" name="full_name" maxlength="150" value="<?= ah($spOld['full_name']) ?>"<?= $spStudent ? ' readonly' : '' ?> required>
                            </div>

                            <div class="ax-field">
                                <label for="email"><?= spe('sp_l_email') ?></label>
                                <input class="ax-input" type="email" id="email" name="email" maxlength="150" value="<?= ah($spOld['email']) ?>"<?= $spStudent ? ' readonly' : '' ?> required>
                            </div>

                            <div class="ax-field">
                                <label for="applicant_type"><?= spe('sp_l_type') ?></label>
                                <?php if ($spStudent): ?>
                                    <input class="ax-input" type="text" value="<?= spe('sp_type_student') ?>" readonly>
                                <?php else: ?>
                                    <select class="ax-input" id="applicant_type" name="applicant_type" required>
                                        <option value=""><?= spe('sp_select') ?></option>
                                        <?php foreach ($spApplicant as $av => $ak): ?>
                                            <option value="<?= $av ?>"<?= $spOld['applicant_type'] === $av ? ' selected' : '' ?>><?= spe($ak) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>

                            <div class="ax-field">
                                <label for="student_ref"><?= spe('sp_l_ref') ?></label>
                                <input class="ax-input" type="text" id="student_ref" name="student_ref" maxlength="60" value="<?= ah($spOld['student_ref']) ?>"<?= $spStudent ? ' readonly' : '' ?>>
                                <div class="sp-hint"><?= spe('sp_h_ref') ?></div>
                            </div>

                            <div class="ax-field">
                                <label for="phone"><?= spe('sp_l_phone') ?></label>
                                <input class="ax-input" type="tel" id="phone" name="phone" maxlength="30" value="<?= ah($spOld['phone']) ?>" required>
                            </div>

                            <div class="ax-field">
                                <label for="dob"><?= spe('sp_l_dob') ?></label>
                                <input class="ax-input" type="date" id="dob" name="dob" value="<?= ah($spOld['dob']) ?>" required>
                            </div>

                            <div class="ax-field">
                                <label for="gender"><?= spe('sp_l_gender') ?></label>
                                <select class="ax-input" id="gender" name="gender" required>
                                    <option value=""><?= spe('sp_select') ?></option>
                                    <?php foreach (['Male' => 'sp_g_male', 'Female' => 'sp_g_female', 'Other' => 'sp_g_other'] as $g => $gk): ?>
                                        <option value="<?= $g ?>"<?= $spOld['gender'] === $g ? ' selected' : '' ?>><?= spe($gk) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="ax-field">
                                <label for="country"><?= spe('sp_l_country') ?></label>
                                <input class="ax-input" type="text" id="country" name="country" maxlength="100" value="<?= ah($spOld['country']) ?>" required>
                            </div>

                            <div class="ax-field">
                                <label for="citizenship"><?= spe('sp_l_citizenship') ?></label>
                                <input class="ax-input" type="text" id="citizenship" name="citizenship" maxlength="100" value="<?= ah($spOld['citizenship']) ?>" required>
                            </div>

                            <div class="sp-sec"><i class="fa-solid fa-graduation-cap"></i> <?= spe('sp_sec_academic') ?></div>

                            <div class="ax-field">
                                <label for="college"><?= spe('sp_l_college') ?></label>
                                <input class="ax-input" type="text" id="college" name="college" maxlength="190" value="<?= ah($spOld['college']) ?>" required>
                            </div>

                            <div class="ax-field">
                                <label for="gpa"><?= spe('sp_l_gpa') ?></label>
                                <input class="ax-input" type="number" step="0.01" min="0" max="5" id="gpa" name="gpa" value="<?= ah($spOld['gpa']) ?>" required>
                                <div class="sp-hint"><?= spe('sp_h_gpa') ?></div>
                            </div>

                            <div class="ax-field full">
                                <label for="scholarship_type"><?= spe('sp_l_scholarship') ?></label>
                                <select class="ax-input" id="scholarship_type" name="scholarship_type" required>
                                    <?php foreach ($spTypes as $t): ?>
                                        <option value="<?= ah($t) ?>"<?= $spOld['scholarship_type'] === $t ? ' selected' : '' ?>><?= ah($spTypeTr[$t] ?? $t) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="sp-sec"><i class="fa-solid fa-wallet"></i> <?= spe('sp_sec_fin') ?></div>

                            <div class="ax-field">
                                <label for="currency"><?= spe('sp_l_currency') ?></label>
                                <select class="ax-input" id="currency" name="currency" required>
                                    <?php foreach (array_keys($spCurrencies) as $cc): ?>
                                        <option value="<?= $cc ?>"<?= $spOld['currency'] === $cc ? ' selected' : '' ?>><?= $cc ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="ax-field">
                                <label for="family_income"><?= spe('sp_l_income') ?> <span class="sp-cur"><?= ah($spOld['currency']) ?></span></label>
                                <input class="ax-input" type="number" step="0.01" min="0" id="family_income" name="family_income" value="<?= ah($spOld['family_income']) ?>" required>
                            </div>

                            <div class="ax-field">
                                <label for="income_source"><?= spe('sp_l_source') ?></label>
                                <select class="ax-input" id="income_source" name="income_source" required>
                                    <option value=""><?= spe('sp_select') ?></option>
                                    <?php foreach ($spSources as $sv => $sk): ?>
                                        <option value="<?= ah($sv) ?>"<?= $spOld['income_source'] === $sv ? ' selected' : '' ?>><?= spe($sk) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="ax-field">
                                <label for="monthly_expense"><?= spe('sp_l_expense') ?> <span class="sp-cur"><?= ah($spOld['currency']) ?></span></label>
                                <input class="ax-input" type="number" step="0.01" min="0" id="monthly_expense" name="monthly_expense" value="<?= ah($spOld['monthly_expense']) ?>" required>
                            </div>

                            <div class="ax-field">
                                <label for="family_members"><?= spe('sp_l_members') ?></label>
                                <input class="ax-input" type="number" min="1" max="30" id="family_members" name="family_members" value="<?= ah($spOld['family_members']) ?>" required>
                            </div>

                            <div class="ax-field">
                                <label for="dependents"><?= spe('sp_l_dependents') ?></label>
                                <input class="ax-input" type="number" min="0" max="30" id="dependents" name="dependents" value="<?= ah($spOld['dependents']) ?>" required>
                                <div class="sp-hint"><?= spe('sp_h_dependents') ?></div>
                            </div>

                            <div class="ax-field">
                                <label for="has_loan"><?= spe('sp_l_loan') ?></label>
                                <select class="ax-input" id="has_loan" name="has_loan">
                                    <option value="0"<?= $spOld['has_loan'] !== '1' ? ' selected' : '' ?>><?= spe('sp_no') ?></option>
                                    <option value="1"<?= $spOld['has_loan'] === '1' ? ' selected' : '' ?>><?= spe('sp_yes') ?></option>
                                </select>
                            </div>

                            <div class="ax-field full" id="loanBox">
                                <label for="loan_details"><?= spe('sp_l_loan_d') ?> <span style="font-weight:400;color:var(--ax-muted)"><?= spe('sp_if_yes') ?></span></label>
                                <textarea class="ax-input ta" id="loan_details" name="loan_details" maxlength="1000" rows="2"><?= ah($spOld['loan_details']) ?></textarea>
                            </div>

                            <div class="ax-field full">
                                <label for="assets"><?= spe('sp_l_assets') ?> <span style="font-weight:400;color:var(--ax-muted)"><?= spe('sp_optional') ?></span></label>
                                <textarea class="ax-input ta" id="assets" name="assets" maxlength="1000" rows="2"><?= ah($spOld['assets']) ?></textarea>
                            </div>

                            <div class="ax-field full">
                                <label for="reason"><?= spe('sp_l_reason') ?></label>
                                <textarea class="ax-input ta" id="reason" name="reason" maxlength="2000" rows="5" required><?= ah($spOld['reason']) ?></textarea>
                                <div class="sp-hint"><?= spe('sp_h_reason') ?> <span id="reasonCount"></span></div>
                            </div>
                        </div>

                        <label class="sp-check">
                            <input type="checkbox" name="declare" value="1" required>
                            <span><?= spe('sp_declare') ?></span>
                        </label>

                        <button type="submit" class="ax-btn ax-btn-primary">
                            <?= spe('sp_submit') ?> <i class="fa-solid fa-arrow-right"></i>
                        </button>
                    </form>
                <?php endif; ?>

                <?php if ($spSchemaOk && $spView !== 'otp'): ?>
                    <!-- Check application status -->
                    <div class="sp-status" id="status">
                        <h4><i class="fa-solid fa-magnifying-glass"></i> <?= spe('sp_status_h') ?></h4>
                        <p class="ax-sub" style="margin-bottom:14px"><?= spe('sp_status_sub') ?></p>

                        <?php if ($spStatusRow): ?>
                            <div class="sp-result">
                                <div>
                                    <b><?= ah($spStatusRow['ref_no']) ?></b>
                                    <span><?= ah($spTypeTr[$spStatusRow['scholarship_type']] ?? ($spStatusRow['scholarship_type'] ?: sp('sp_l_scholarship'))) ?> &middot; <?= spe('sp_submitted_on', ['date' => date('d/m/Y', strtotime($spStatusRow['applied_at']))]) ?></span>
                                </div>
                                <span class="sp-pill <?= ah($spStatusRow['status']) ?>">
                                    <?= ah($spStatusLabel[$spStatusRow['status']] ?? $spStatusRow['status']) ?><?= ($spStatusRow['status'] === 'approved' && !empty($spStatusRow['approved_percent'])) ? ' &middot; ' . (int)$spStatusRow['approved_percent'] . '%' : '' ?>
                                </span>
                            </div>
                            <?php if ($spStatusRow['status'] === 'rejected'): ?>
                                <p class="sp-hint"><?= spe('sp_hint_rejected') ?></p>
                            <?php endif; ?>
                        <?php elseif ($spStatusErr !== ''): ?>
                            <div class="ax-alert error">
                                <i class="fa-solid fa-circle-exclamation"></i>
                                <span><?= ah($spStatusErr) ?></span>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="scholarship-portal.php#status" class="sp-status-form">
                            <?= auth_csrf_field(); ?>
                            <input type="hidden" name="action" value="status">
                            <div class="ax-field">
                                <label for="st_email"><?= spe('sp_l_email') ?></label>
                                <input class="ax-input" type="email" id="st_email" name="st_email" maxlength="150" value="<?= ah($spStatusIn['email'] !== '' ? $spStatusIn['email'] : ($spDone['email'] ?? '')) ?>" required>
                            </div>
                            <div class="ax-field">
                                <label for="st_ref"><?= spe('sp_l_refno') ?></label>
                                <input class="ax-input" type="text" id="st_ref" name="st_ref" maxlength="20" placeholder="SCH-2026-00001" value="<?= ah($spStatusIn['ref'] !== '' ? $spStatusIn['ref'] : ($spDone['ref'] ?? '')) ?>" required>
                            </div>
                            <button type="submit" class="ax-btn ax-btn-primary"><?= spe('sp_status_btn') ?></button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

    <!-- Footer Part -->
    <?php include __DIR__ . '/includes/others-footer.php'; ?>

    <!-- Offcanvas Menu Part -->
    <?php include __DIR__ . '/includes/offcanvas-menu.php'; ?>


    <!-- Search Area -->
    <div class="search-input-area">
        <div class="container">
            <div class="search-input-inner">
                <div class="input-div">
                    <input class="search-input autocomplete ui-autocomplete-input" type="text" data-placeholder="search_placeholder" placeholder="Search by keyword or #" autocomplete="off">
                    <button><i class="far fa-search"></i></button>
                </div>
            </div>
        </div>
        <div id="close" class="search-close-icon">
            <i class="far fa-times"></i>
        </div>
    </div>

    <!-- Back To Top -->
    <div class="progress-wrap">
        <svg class="progress-circle svg-content" width="100%" height="100%" viewBox="-1 -1 102 102">
            <path
                d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98"
                style="transition: stroke-dashoffset 10ms linear 0s; stroke-dasharray: 307.919, 307.919; stroke-dashoffset: 307.919;"
            ></path>
        </svg>
    </div>

    <!-- rts back to top end -->
    <div id="anywhere-home" class="">
    </div>


    <!-- scripts -->
    <!-- jquery js -->
    <script src="assets/js/vendor/jquery.min.js"></script>
    <!-- bootstrap 5.0.2 -->
    <script src="assets/js/plugins/bootstrap.min.js"></script>
    <!-- jquery ui js -->
    <script src="assets/js/vendor/jquery-ui.js"></script>
    <!-- wow js -->
    <script src="assets/js/vendor/waw.js"></script>
    <!-- mobile menu -->
    <script src="assets/js/vendor/metismenu.js"></script>
    <!-- magnific popup -->
    <script src="assets/js/vendor/magnifying-popup.js"></script>
    <!-- swiper JS 10.2.0 -->
    <script src="assets/js/plugins/swiper.js"></script>
    <!-- counterup -->
    <script src="assets/js/plugins/counterup.js"></script>
    <script src="assets/js/vendor/waypoint.js"></script>
    <script src="assets/js/plugins/jarallax.min.js"></script>
    <!-- isotop mesonary -->
    <script src="assets/js/plugins/isotop.js"></script>
    <script src="assets/js/plugins/imagesloaded.pkgd.min.js"></script>
    <script src="assets/js/plugins/sticky-sidebar.js"></script>
    <script src="assets/js/plugins/resize-sensor.js"></script>
    <script src="assets/js/plugins/twinmax.js"></script>
    <!-- dymanic Contact Form -->
    <script src="assets/js/plugins/contact.form.js"></script>
    <script src="assets/js/plugins/nice-select.min.js"></script>
    <!-- main Js -->
    <script src="assets/js/main.js"></script>
    <script src="assets/js/global-search.js"></script>

    <script>
    function changeLanguage(lang){
        fetch("set-language.php", {
            method: "POST",
            headers: {"Content-Type":"application/x-www-form-urlencoded"},
            body: "lang=" + lang
        }).then(function(){
            location.reload();
        });
    }
    </script>

    <script>
    (function () {
        var loan = document.getElementById('has_loan'), box = document.getElementById('loanBox');
        function syncLoan() { if (loan && box) box.hidden = loan.value !== '1'; }
        if (loan) { loan.addEventListener('change', syncLoan); syncLoan(); }
        var cur = document.getElementById('currency');
        if (cur) cur.addEventListener('change', function () {
            document.querySelectorAll('.sp-cur').forEach(function (s) { s.textContent = cur.value; });
        });
        var r = document.getElementById('reason'), rc = document.getElementById('reasonCount');
        function count() { if (r && rc) rc.textContent = '(' + r.value.trim().length + '/2000)'; }
        if (r) { r.addEventListener('input', count); count(); }
        var code = document.getElementById('code');
        if (code) code.addEventListener('input', function () { code.value = code.value.replace(/\D/g, '').slice(0, 6); });
    })();
    </script>

    <script src="assets/js/auth-pages.js"></script>
</body>

</html>
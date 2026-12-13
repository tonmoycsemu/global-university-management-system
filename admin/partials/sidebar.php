<?php
/* Admin sidebar: one file for every admin page.
   To add a menu item, edit only this file. */
require_once __DIR__ . '/../rbac.php';
if (function_exists('rbac_role') && rbac_role() !== 'admin') {
    /* every other role gets a short menu with only its own pages */
    include __DIR__ . '/sidebar-role.php';
    return;
}
?>
<nav class="sidebar sidebar-offcanvas" id="sidebar">
    <ul class="nav" id="sidebarMenu">
        <li class="nav-item">
            <a class="nav-link" href="index.php">
                <i class="fa-solid fa-gauge-high menu-icon"></i>
                <span class="menu-title">Dashboard</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#websiteMenu" aria-expanded="false" aria-controls="websiteMenu">
                <i class="fa-solid fa-list-check menu-icon"></i>
                <span class="menu-title">Important List</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="websiteMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="web-home.php">
                            Home Details
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-admission.php">
                            Admission
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-scholarship.php">
                            Scholarship
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="student-reviews.php">
                            Student Reviews
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#internationalMenu" aria-expanded="false" aria-controls="internationalMenu">
                <i class="fa-solid fa-earth-americas menu-icon"></i>
                <span class="menu-title">Intl. Students</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="internationalMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="web-scholarship-applicants.php">
                            Scholarship List
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-apply-ug-list.php">
                            Apply UG's List
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-apply-pg-list.php">
                            Apply PG's List
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-payment-list.php">
                            Payment List
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="intl-student-users-list.php">
                            Intl Users List
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="exam-manager.php">
                            Entrance Exam
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#academicOpsMenu" aria-expanded="false" aria-controls="academicOpsMenu">
                <i class="fa-solid fa-building-columns menu-icon"></i>
                <span class="menu-title">Academic &amp; Finance</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>
            <div class="collapse submenu" id="academicOpsMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item"><a class="nav-link" href="semesters.php">Semesters</a></li>
                    <li class="nav-item"><a class="nav-link" href="routine-manager.php">Class Routine</a></li>
                    <li class="nav-item"><a class="nav-link" href="exam-schedule.php">Exam Schedule</a></li>
                    <li class="nav-item"><a class="nav-link" href="faculty-courses.php">Faculty &harr; Course</a></li>
                    <li class="nav-item"><a class="nav-link" href="student-fees.php">Student Fees</a></li>
                    <li class="nav-item"><a class="nav-link" href="course-enrollments.php">Course Enrollments</a></li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#canvas-mobile-menu" aria-expanded="false" aria-controls="canvas-mobile-menu">
                <i class="fa-solid fa-mobile-screen-button menu-icon"></i>
                <span class="menu-title">Canvas &amp; Mobile</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="canvas-mobile-menu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="canvas.php">
                            Off-Canvas Menu
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="mobile-menu.php">
                            Mobile Menu
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#footer-right-side-menu" aria-expanded="false" aria-controls="footer-right-side-menu">
                <i class="fa-solid fa-table-columns menu-icon"></i>
                <span class="menu-title">Footer &amp; Right Side</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="footer-right-side-menu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="index-footer.php">
                            Home Footer
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="others-footer.php">
                            Other Pages Footer
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="notice-footer.php">
                            Notice Footer
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="dept-pages-right-side.php">
                            Dept. Pages Right Side
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="admission-right-side.php">
                            Admission Right Side
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="scholarship-right-side.php">
                            Scholarship Right Side
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="blog-details-right-side.php">
                            Blog Details Right Side
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#others-page-menu" aria-expanded="false" aria-controls="others-page-menu">
                <i class="fa-solid fa-pager menu-icon"></i>
                <span class="menu-title">Other's Page</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="others-page-menu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="web-athletics.php">
                            Athletics Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-research.php">
                            Research Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-about.php">
                            About Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-intake.php">
                            Intake Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-campus.php">
                            Campus Life Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-alumni.php">
                            Alumni Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-academic-overview.php">
                            Academic Overview
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-academic-area.php">
                            Academic Areas
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#programMenu" aria-expanded="false" aria-controls="programMenu">
                <i class="fa-solid fa-layer-group menu-icon"></i>
                <span class="menu-title">Program &amp; Courses</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="programMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="programs.php">
                            Programs
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="courses-list.php">
                            Courses
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#studentsloginMenu" aria-expanded="false" aria-controls="studentsloginMenu">
                <i class="fa-solid fa-user-graduate menu-icon"></i>
                <span class="menu-title">Students Login</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="studentsloginMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="student-registration-requests.php">
                            Student Registration
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="password-reset-requests.php">
                            Password Reset
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#resultsMenu" aria-expanded="false" aria-controls="resultsMenu">
                <i class="fa-solid fa-square-poll-vertical menu-icon"></i>
                <span class="menu-title">Results</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="resultsMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="students-list.php">
                            Student List
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="students-result-semester.php">
                            Semester-wise Result
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="transcripts.php">
                            Transcripts &amp; QR
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#departmentsMenu" aria-expanded="false" aria-controls="departmentsMenu">
                <i class="fa-solid fa-building-columns menu-icon"></i>
                <span class="menu-title">Departments</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="departmentsMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="cse-curriculum.php">
                            CSE (Curriculum)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="swe-curriculum.php">
                            SWE (Curriculum)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="ds-curriculum.php">
                            DS (Curriculum)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="eee-curriculum.php">
                            EEE (Curriculum)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="ba-curriculum.php">
                            BA (Curriculum)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="economics-curriculum.php">
                            Economics (Curriculum)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="english-curriculum.php">
                            English (Curriculum)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="law-curriculum.php">
                            LAW (Curriculum)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="cse-intro-about.php">
                            CSE Intro &amp; About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="swe-intro-about.php">
                            SWE Intro &amp; About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="ds-intro-about.php">
                            DS Intro &amp; About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="eee-intro-about.php">
                            EEE Intro &amp; About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="ba-intro-about.php">
                            BA Intro &amp; About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="economics-intro-about.php">
                            Economics Intro &amp; About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="english-intro-about.php">
                            English Intro &amp; About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="law-intro-about.php">
                            LAW Intro &amp; About
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#facultyMenu" aria-expanded="false" aria-controls="facultyMenu">
                <i class="fa-solid fa-chalkboard-user menu-icon"></i>
                <span class="menu-title">Faculty</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="facultyMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="faculty-members.php">
                            Faculty Members
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="faculty-add.php">
                            Add Faculty
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#tuitionfeeMenu" aria-expanded="false" aria-controls="tuitionfeeMenu">
                <i class="fa-solid fa-money-bill-wave menu-icon"></i>
                <span class="menu-title">Tuition Fee</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="tuitionfeeMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="tuitionintro.php">
                            Tuition Intro
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="flat-rate.php">
                            Flat Rate
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="per-credit-rate.php">
                            Per Credit Rate
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#bannercategoryMenu" aria-expanded="false" aria-controls="bannercategoryMenu">
                <i class="fa-solid fa-images menu-icon"></i>
                <span class="menu-title">Banner Category</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="bannercategoryMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="breadcrumb-banner.php">
                            Breadcrumb Banner
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="department-breadcrumb-banner.php">
                            Department Banner
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#noticeMenu" aria-expanded="false" aria-controls="noticeMenu">
                <i class="fa-solid fa-bullhorn menu-icon"></i>
                <span class="menu-title">Notice</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="noticeMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="leftside-notice.php">
                            Left Side Notice
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="rightside-notice.php">
                            Right Side Notice
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#eventsMenu" aria-expanded="false" aria-controls="eventsMenu">
                <i class="fa-solid fa-calendar-days menu-icon"></i>
                <span class="menu-title">Events</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="eventsMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="web-events.php">
                            Events Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-event-details.php">
                            Event Details Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-upcoming-events.php">
                            Upcoming Events
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-event-bookings.php">
                            Event Bookings
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link menu-toggle" href="#blogsMenu" aria-expanded="false" aria-controls="blogsMenu">
                <i class="fa-solid fa-newspaper menu-icon"></i>
                <span class="menu-title">Blogs</span>
                <i class="menu-arrow fa-solid fa-chevron-right"></i>
            </a>

            <div class="collapse submenu" id="blogsMenu">
                <ul class="nav flex-column sub-menu">
                    <li class="nav-item">
                        <a class="nav-link" href="web-blog.php">
                            Blog Page
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="web-blog-details.php">
                            Blog Details Page
                        </a>
                    </li>
                </ul>
            </div>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="subscribers.php">
                <i class="fa-solid fa-envelope-open-text menu-icon"></i>
                <span class="menu-title">Subscribers</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="student-users-list.php">
                <i class="fa-solid fa-id-card menu-icon"></i>
                <span class="menu-title">All Student Users</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="staff-edit.php">
                <i class="fa-solid fa-clipboard-user menu-icon"></i>
                <span class="menu-title">Staff</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="web-contact.php">
                <i class="fa-solid fa-address-book menu-icon"></i>
                <span class="menu-title">Contact</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="admin-users.php">
                <i class="fa-solid fa-users-gear menu-icon"></i>
                <span class="menu-title">Users &amp; Roles</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="logout.php">
                <i class="fa-solid fa-right-from-bracket menu-icon"></i>
                <span class="menu-title">Logout</span>
            </a>
        </li>

    </ul>
</nav>

<script>
/* highlight the current page in the sidebar and open its group */
(function () {
    var page = (location.pathname.split('/').pop() || 'index.php').toLowerCase();
    var links = document.querySelectorAll('#sidebar a.nav-link[href]');
    for (var i = 0; i < links.length; i++) {
        if ((links[i].getAttribute('href') || '').toLowerCase() !== page) continue;
        links[i].classList.add('active');
        var li = links[i].closest('li.nav-item'); if (li) li.classList.add('active');
        var sub = links[i].closest('.submenu');
        if (sub) {
            sub.classList.add('show');
            var t = document.querySelector('#sidebar a.menu-toggle[href="#' + sub.id + '"]');
            if (t) { t.setAttribute('aria-expanded', 'true'); var top = t.closest('li.nav-item'); if (top) top.classList.add('active'); }
        }
        break;
    }
})();
</script>
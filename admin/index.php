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
?>

<!DOCTYPE html>
<html lang="en">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <title>Admin Panel</title>
        <link rel="stylesheet" href="vendors/ti-icons/css/themify-icons.css">
        <link rel="stylesheet" href="vendors/base/vendor.bundle.base.css">
        <link rel="stylesheet" href="css/style.css">
        <link rel="shortcut icon" href="images/fav.png" />
        <link rel="stylesheet" href="assets/css/all.min.css">

        <style>
            /* STUDENT DASHBOARD - BASE STYLES */
            .sd {
                --ink: #0f172a;
                --mute: #64748b;
                --line: #e8ebf1;
                font-family: Inter, "Segoe UI", system-ui, -apple-system, Roboto, Arial, sans-serif;
                color: var(--ink);
            }

            .sd * {
                box-sizing: border-box;
            }

            /* DASHBOARD HEADER */
            .sd-head {
                display: flex;
                align-items: flex-end;
                justify-content: space-between;
                gap: 16px;
                flex-wrap: wrap;
                margin-bottom: 26px;
            }

            .sd-head h1 {
                margin: 0;
                font-size: 32px;
                font-weight: 800;
                letter-spacing: -.02em;
                line-height: 1.15;
            }

            .sd-head p {
                margin: 6px 0 0;
                color: var(--mute);
                font-size: 15px;
            }

            .sd-chip {
                display: inline-flex;
                align-items: center;
                gap: 9px;
                padding: 10px 18px;
                border: 1px solid var(--line);
                background: #fff;
                border-radius: 999px;
                font-weight: 700;
                font-size: 14px;
                color: #334155;
                box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
            }

            .sd-chip i {
                color: #2563eb;
            }

            /* COMMON CARD */
            .sd-card {
                background: #fff;
                border: 1px solid #eceef3;
                border-radius: 26px;
                box-shadow: 0 12px 34px rgba(15, 23, 42, .06);
            }

            /* STATISTICS CARDS */
            .sd-stats {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 22px;
                margin-bottom: 24px;
            }

            .sd-stat {
                position: relative;
                overflow: hidden;
                padding: 24px 24px 0;
                transition: transform .18s, box-shadow .18s;
            }

            .sd-stat:hover {
                transform: translateY(-4px);
                box-shadow: 0 20px 44px rgba(15, 23, 42, .1);
            }

            .sd-stat-top {
                display: flex;
                align-items: center;
                justify-content: space-between;
            }

            .sd-ico {
                width: 54px;
                height: 54px;
                border-radius: 17px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 21px;
            }

            .sd-trend {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 6px 12px;
                border-radius: 999px;
                font-size: 13px;
                font-weight: 800;
            }

            .sd-trend i {
                font-size: 11px;
            }

            .sd-trend.trend-up {
                background: #dcfce7;
                color: #15803d;
            }

            .sd-trend.trend-down {
                background: #ffe4e6;
                color: #be123c;
            }

            .sd-num {
                display: block;
                margin-top: 20px;
                font-size: 36px;
                font-weight: 800;
                letter-spacing: -.03em;
                line-height: 1;
            }

            .sd-lab {
                display: block;
                margin-top: 8px;
                color: var(--ink);
                font-weight: 700;
                font-size: 15px;
            }

            .sd-lab small {
                color: var(--mute);
                font-weight: 600;
                font-size: 13px;
            }

            .sd-spark {
                display: block;
                width: calc(100% + 48px);
                height: 54px;
                margin: 10px -24px 0;
            }

            /* REPORT SECTION */
            .sd-report {
                padding: 34px 38px;
            }

            .sd-report-h {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 28px;
                padding-bottom: 20px;
                border-bottom: 1px dashed var(--line);
            }

            .sd-report-h h3 {
                margin: 0;
                font-size: 22px;
                font-weight: 800;
                display: flex;
                align-items: center;
                gap: 12px;
            }

            .sd-report-h h3 i {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                background: #e8edff;
                color: #2563eb;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 16px;
            }

            .sd-grid {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(0, 1.05fr) minmax(0, 1.25fr);
                gap: 44px;
                align-items: center;
            }

            /* REPORT SUMMARY */
            .sd-big {
                font-size: 68px;
                font-weight: 800;
                letter-spacing: -.04em;
                line-height: 1;
                background: linear-gradient(120deg, #1e3a8a, #2563eb 60%, #60a5fa);
                -webkit-background-clip: text;
                background-clip: text;
                color: transparent;
            }

            .sd-big-l {
                margin: 8px 0 14px;
                font-size: 24px;
                font-weight: 800;
            }

            .sd-desc {
                margin: 0;
                color: var(--mute);
                font-size: 15px;
                line-height: 1.75;
            }

            /* DONUT CHART */
            .sd-donut {
                position: relative;
                width: 210px;
                height: 210px;
                margin: 0 auto;
            }

            .sd-donut svg {
                width: 100%;
                height: 100%;
                transform: rotate(-90deg);
            }

            .sd-donut .sd-bg {
                fill: none;
                stroke: #f1f3f7;
                stroke-width: 22;
            }

            .sd-seg {
                transition: opacity .15s;
            }

            .sd-donut:hover .sd-seg {
                opacity: .55;
            }

            .sd-donut .sd-seg:hover {
                opacity: 1;
            }

            .sd-center {
                position: absolute;
                inset: 0;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
            }

            .sd-center b {
                font-size: 40px;
                font-weight: 800;
                letter-spacing: -.03em;
                line-height: 1;
            }

            .sd-center span {
                margin-top: 5px;
                color: var(--mute);
                font-size: 13px;
                font-weight: 700;
            }

            /* CHART LEGEND */
            .sd-legend {
                list-style: none;
                margin: 26px 0 0;
                padding: 0;
            }

            .sd-legend li {
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 10px 0;
                border-top: 1px solid #f0f2f6;
                font-size: 15px;
            }

            .sd-legend li:first-child {
                border-top: 0;
            }

            .sd-legend i {
                width: 12px;
                height: 12px;
                border-radius: 50%;
            }

            .sd-legend span {
                color: #334155;
                font-weight: 600;
            }

            .sd-legend b {
                margin-left: auto;
                font-weight: 800;
            }

            /* DEPARTMENT PROGRESS */
            .sd-dep {
                margin-bottom: 22px;
            }

            .sd-dep:last-child {
                margin-bottom: 0;
            }

            .sd-dep-top {
                display: flex;
                justify-content: space-between;
                align-items: baseline;
                margin-bottom: 9px;
                font-size: 15px;
            }

            .sd-dep-top span {
                color: #334155;
                font-weight: 600;
            }

            .sd-dep-top b {
                font-weight: 800;
                font-size: 16px;
            }

            .sd-track {
                height: 12px;
                border-radius: 999px;
                background: #eef0f5;
                overflow: hidden;
            }

            .sd-track i {
                display: block;
                height: 100%;
                border-radius: 999px;
            }

            /* RESPONSIVE DESIGN */
            /* Large Screens */
            @media (max-width: 1399px) {
                .sd-stats {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            /* Tablets */
            @media (max-width: 1199px) {
                .sd-grid {
                    grid-template-columns: 1fr 1fr;
                    gap: 36px;
                }

                .sd-grid > :first-child {
                    grid-column: 1 / -1;
                }
            }

            /* Mobile Devices */
            @media (max-width: 767px) {
                .sd-stats {
                    grid-template-columns: 1fr;
                }

                .sd-grid {
                    grid-template-columns: 1fr;
                }

                .sd-report {
                    padding: 24px 20px;
                }

                .sd-head h1 {
                    font-size: 26px;
                }

                .sd-big {
                    font-size: 54px;
                }
            }
        </style>

    </head>
    <body>
        <div class="container-scroller">
            <!-- Navbar -->
            <nav class="navbar col-lg-12 col-12 p-0 fixed-top d-flex flex-row">
                <!-- Brand Logo -->
                <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-center">
                    <a class="navbar-brand brand-logo me-5" href="index.php">
                        <img src="images/nexora-logo.png" class="me-2" alt="logo" />
                    </a>
                    <a class="navbar-brand brand-logo-mini" href="index.php">
                        <img src="images/logo-mini.png" alt="logo" />
                    </a>
                </div>

                <!-- Navbar Menu -->
                <div class="navbar-menu-wrapper d-flex align-items-center justify-content-end">
                    <!-- Sidebar Toggle -->
                    <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-toggle="minimize">
                        <span class="fa-solid fa-bars"></span>
                    </button>

                    <!-- Right Navbar -->
                    <ul class="navbar-nav navbar-nav-right">
                        <!-- Profile Dropdown -->
                        <li class="nav-item nav-profile dropdown">
                            <div class="dropdown-menu dropdown-menu-right navbar-dropdown"
                                aria-labelledby="profileDropdown">
                            </div>
                        </li>
                    </ul>

                    <!-- Mobile Menu Toggle -->
                    <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center"
                        type="button"
                        data-toggle="offcanvas">
                        <span class="fa-solid fa-bars"></span>
                    </button>
                </div>
            </nav>
            <!-- End Navbar -->

            <!-- Page Body Wrapper -->
            <div class="container-fluid page-body-wrapper">
                <!-- Sidebar -->
                <?php include __DIR__ . '/partials/sidebar.php'; ?>

                <div class="main-panel">
                    <div class="content-wrapper">

                        <div class="sd">

                            <div class="sd-head">
                                <div>
                                    <h1>University Management Dashboard</h1>
                                    <p>A complete overview of students, programs, faculty and global admissions.</p>
                                </div>
                                <span class="sd-chip">
                                    <i class="fa-regular fa-calendar"></i> Last 30 days
                                </span>
                            </div>

                            <!-- Stat cards -->
                            <div class="sd-stats">
                                <div class="sd-card sd-stat">
                                    <div class="sd-stat-top">
                                        <div class="sd-ico" style="background:#dbeafe;color:#2563eb">
                                            <i class="fa-solid fa-user-graduate"></i>
                                        </div>
                                        <span class="sd-trend trend-down">
                                            <i class="fa-solid fa-arrow-trend-down"></i> 0.12%
                                        </span>
                                    </div>
                                    <b class="sd-num">34,040</b>
                                    <span class="sd-lab">Total Students <small>· Last 30 days</small></span>
                                    <svg class="sd-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
                                        <defs>
                                            <linearGradient id="g2563eb" x1="0" y1="0" x2="0" y2="1">
                                                <stop offset="0" stop-color="#2563eb" stop-opacity=".28"/>
                                                <stop offset="1" stop-color="#2563eb" stop-opacity="0"/>
                                            </linearGradient>
                                        </defs>
                                        <polygon points="0,40 0,12 17,10 34,14 51,11 68,15 85,13 102,17 120,16 120,40" fill="url(#g2563eb)"/><polyline points="0,12 17,10 34,14 51,11 68,15 85,13 102,17 120,16" fill="none" stroke="#2563eb" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </div>
                                <div class="sd-card sd-stat">
                                    <div class="sd-stat-top">
                                        <div class="sd-ico" style="background:#ede9fe;color:#7c3aed">
                                            <i class="fa-solid fa-book-open"></i>
                                        </div>
                                        <span class="sd-trend trend-down">
                                            <i class="fa-solid fa-arrow-trend-down"></i> 0.47%
                                        </span>
                                    </div>
                                    <b class="sd-num">47,033</b>
                                    <span class="sd-lab">Active Courses <small>· Last 30 days</small></span>
                                    <svg class="sd-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
                                        <defs>
                                            <linearGradient id="g7c3aed" x1="0" y1="0" x2="0" y2="1">
                                                <stop offset="0" stop-color="#7c3aed" stop-opacity=".28"/>
                                                <stop offset="1" stop-color="#7c3aed" stop-opacity="0"/>
                                            </linearGradient>
                                        </defs>
                                        <polygon points="0,40 0,10 17,12 34,11 51,14 68,13 85,16 102,15 120,18 120,40" fill="url(#g7c3aed)"/>
                                        <polyline points="0,10 17,12 34,11 51,14 68,13 85,16 102,15 120,18" fill="none" stroke="#7c3aed" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </div>
                                <div class="sd-card sd-stat">
                                    <div class="sd-stat-top">
                                        <div class="sd-ico" style="background:#cffafe;color:#0891b2">
                                            <i class="fa-solid fa-book-bookmark"></i>
                                        </div>
                                        <span class="sd-trend trend-up">
                                            <i class="fa-solid fa-arrow-trend-up"></i> 64.00%
                                        </span>
                                    </div>
                                    <b class="sd-num">40,016</b>
                                    <span class="sd-lab">Curriculum Subjects <small>· Last 30 days</small></span>
                                    <svg class="sd-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
                                        <defs>
                                            <linearGradient id="g0891b2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0891b2" stop-opacity=".28"/>
                                                <stop offset="1" stop-color="#0891b2" stop-opacity="0"/>
                                            </linearGradient>
                                        </defs>
                                        <polygon points="0,40 0,28 17,24 34,25 51,20 68,16 85,17 102,10 120,6 120,40" fill="url(#g0891b2)"/>
                                        <polyline points="0,28 17,24 34,25 51,20 68,16 85,17 102,10 120,6" fill="none" stroke="#0891b2" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </div>
                                <div class="sd-card sd-stat">
                                    <div class="sd-stat-top">
                                        <div class="sd-ico" style="background:#dcfce7;color:#16a34a">
                                            <i class="fa-solid fa-layer-group"></i>
                                        </div>
                                        <span class="sd-trend trend-up">
                                            <i class="fa-solid fa-arrow-trend-up"></i> 23.00%
                                        </span>
                                    </div>
                                    <b class="sd-num">61,344</b>
                                    <span class="sd-lab">Programs <small>· Last 30 days</small></span>
                                    <svg class="sd-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
                                        <defs>
                                            <linearGradient id="g16a34a" x1="0" y1="0" x2="0" y2="1">
                                                <stop offset="0" stop-color="#16a34a" stop-opacity=".28"/>
                                                <stop offset="1" stop-color="#16a34a" stop-opacity="0"/>
                                            </linearGradient>
                                        </defs>
                                        <polygon points="0,40 0,24 17,22 34,23 51,18 68,19 85,14 102,12 120,9 120,40" fill="url(#g16a34a)"/>
                                        <polyline points="0,24 17,22 34,23 51,18 68,19 85,14 102,12 120,9" fill="none" stroke="#16a34a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                </div>
                            </div>

                            <!-- Academic reports -->
                            <div class="sd-card sd-report">
                                <div class="sd-report-h"><h3><i class="fa-solid fa-chart-pie"></i> Academic Reports</h3></div>

                                <div class="sd-grid">
                                    <!-- Left -->
                                    <div>
                                        <div class="sd-big">33,500</div>
                                        <div class="sd-big-l">Student Activities</div>
                                        <p class="sd-desc">This section shows the total number of student activities within the selected period (attendance, classes, learning sessions, and engagement across courses/programs).</p>
                                    </div>

                                    <!-- Donut -->
                                    <div>
                                        <div class="sd-donut">
                                            <svg viewBox="0 0 200 200" role="img" aria-label="Activity split">
                                                <circle class="sd-bg" cx="100" cy="100" r="78"/>
                                                
                                                <circle class="sd-seg" cx="100" cy="100" r="78" fill="none" stroke="#22c55e" stroke-width="22" stroke-linecap="round" stroke-dasharray="81.20 490.09" stroke-dashoffset="-2.50">
                                                    <title>Offline Classes: 22,789</title>
                                                </circle>
                                                
                                                <circle class="sd-seg" cx="100" cy="100" r="78" fill="none" stroke="#6366f1" stroke-width="22" stroke-linecap="round" stroke-dasharray="353.13 490.09" stroke-dashoffset="-88.70">
                                                    <title>Online Classes: 94,678</title>
                                                </circle>
                                                
                                                <circle class="sd-seg" cx="100" cy="100" r="78" fill="none" stroke="#f59e0b" stroke-width="22" stroke-linecap="round" stroke-dasharray="40.76 490.09" stroke-dashoffset="-446.83">
                                                    <title>Assessments / Exams: 12,097</title>
                                                </circle>
                                            </svg>
                                            <div class="sd-center"><b>73%</b>
                                                <span>Online</span>
                                            </div>
                                        </div>
                                        <ul class="sd-legend">
                                            <li>
                                                <i style="background:#22c55e"></i>
                                                <span>Offline Classes</span><b>22,789</b>
                                            </li>
                                            <li>
                                                <i style="background:#6366f1"></i>
                                                <span>Online Classes</span><b>94,678</b>
                                            </li>
                                            <li>
                                                <i style="background:#f59e0b"></i><span>Assessments / Exams</span><b>12,097</b>
                                            </li>
                                        </ul>
                                    </div>

                                    <!-- Departments -->
                                    <div>
                                        <div class="sd-dep">
                                            <div class="sd-dep-top">
                                                <span>Department of CSE</span><b>524</b>
                                            </div>
                                            <div class="sd-track">
                                                <i style="width:55%;background:linear-gradient(90deg,#2563eb,#60a5fa)"></i>
                                            </div>
                                        </div>
                                        <div class="sd-dep">
                                            <div class="sd-dep-top">
                                                <span>Department of EEE</span><b>722</b>
                                            </div>
                                            <div class="sd-track">
                                                <i style="width:76%;background:linear-gradient(90deg,#7c3aed,#a78bfa)"></i>
                                            </div>
                                        </div>
                                        <div class="sd-dep">
                                            <div class="sd-dep-top">
                                                <span>Department of BBA</span><b>173</b>
                                            </div>
                                            <div class="sd-track">
                                                <i style="width:18%;background:linear-gradient(90deg,#0891b2,#22d3ee)"></i>
                                            </div>
                                        </div>
                                        <div class="sd-dep">
                                            <div class="sd-dep-top">
                                                <span>Department of English</span><b>945</b>
                                            </div>
                                            <div class="sd-track">
                                                <i style="width:100%;background:linear-gradient(90deg,#16a34a,#4ade80)"></i>
                                            </div>
                                        </div>
                                        <div class="sd-dep">
                                            <div class="sd-dep-top">
                                                <span>Department of Law</span><b>553</b>
                                            </div>
                                            <div class="sd-track">
                                                <i style="width:59%;background:linear-gradient(90deg,#ea580c,#fb923c)"></i>
                                            </div>
                                        </div>
                                        <div class="sd-dep">
                                            <div class="sd-dep-top">
                                                <span>Department of Economics</span><b>912</b>
                                            </div>
                                            <div class="sd-track">
                                                <i style="width:97%;background:linear-gradient(90deg,#db2777,#f472b6)"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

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

    </body>

</html>

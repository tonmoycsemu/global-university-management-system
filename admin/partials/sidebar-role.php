<?php
/* Sidebar for non-administrator roles: only the pages this role may open. */
$srRole = rbac_role();
$srCurrent = strtolower(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
?>
<nav class="sidebar sidebar-offcanvas" id="sidebar">
    <ul class="nav" id="sidebarMenu">
        <li class="nav-item" style="padding:14px 22px 6px;color:#8a93a3;font-size:12px;text-transform:uppercase;letter-spacing:.06em">
            <?= htmlspecialchars(RBAC_ROLES[$srRole] ?? '', ENT_QUOTES, 'UTF-8') ?>
        </li>
        <?php foreach (RBAC_MENU as $srPage => $srItem):
            if (!rbac_can($srRole, $srPage)) continue; ?>
        <li class="nav-item<?= $srCurrent === $srPage ? ' active' : '' ?>">
            <a class="nav-link<?= $srCurrent === $srPage ? ' active' : '' ?>" href="<?= $srPage ?>">
                <i class="fa-solid <?= $srItem[1] ?> menu-icon"></i>
                <span class="menu-title"><?= htmlspecialchars($srItem[0], ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
</nav>

<?php
// /SonaCMS/app/footer.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Admin footer for SonaCMS backend pages (admin.php, editor.php).
// Shows the site's support line (config 'support', if set) above the
// "Powered by SonaCMS" credit at the bottom of admin screens.
//
// paths/functions are already loaded by the including page.
?>
<footer class="sona-footer">
    <div class="sona-wrap">
        <?php echo sonaSupportLine(); ?>
        <p class="sona-footer__license"><?php echo licenseFooterText(); ?></p>
    </div>
</footer>

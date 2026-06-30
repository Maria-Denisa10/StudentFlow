<?php
/**
 * StudentFlow - Deconectarea securizată și distrugerea sesiunii
 */
session_start();
session_unset();
session_destroy();

header("Location: login.html");
exit;
?>
<?php
    session_start();

    // Remove all session data and end the session
    $_SESSION = [];
    session_destroy();

    header("Location: index.php");
    exit;

?>  
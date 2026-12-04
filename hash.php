<!-- Run this File separately to generate the scrambled text for admin password and assign to the env variables -->
<?php 
    echo password_hash('YOUR_ADMIN_PASSWORD', PASSWORD_DEFAULT);
?>
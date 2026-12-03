<?php defined('ABSPATH') || exit;
/**
 * @version 1.0.1
 */
?>
<!doctype html>
<html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
        <title><?php echo esc_html((string) get_option('blogname', '')); ?></title>
    </head>
    <body>
        {{ message }}
    </body>
</html>

<?php
/** PWA manifest：名稱跟隨控制面板「網站名稱」 */
require_once __DIR__ . '/inc/config.php';
header('Content-Type: application/manifest+json; charset=utf-8');
echo json_encode(array(
    'name' => site_name(), 'short_name' => site_short_name(), 'start_url' => './main.php', 'scope' => './', 'display' => 'standalone',
    'background_color' => '#ffffff', 'theme_color' => '#1F5EA8',
    'icons' => array(
        array('src' => 'resource/images/app/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'),
        array('src' => 'resource/images/app/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'),
    ),
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

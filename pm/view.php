<?php
/**
 * 單頁視圖：在獨立頁面中顯示一個功能頁（供「分屏」嵌入 iframe）。權限檢查仍由 page.php 完成。
 */
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/menus.php';
require_login();
$user = current_user();
$admin = is_admin();
$name = param('name');
if (!preg_match('/^[a-z0-9_]{1,30}$/', $name) || $name === 'split') $name = '';
$solo = preg_match('/^[a-z0-9_]{1,30}$/', param('solo')) ? param('solo') : '';
$src = 'page.php?name=' . rawurlencode($name) . ($solo !== '' ? '&solo=' . rawurlencode($solo) : '');
if ($name === 'drawing' && preg_match('/^(file|doc|docf):\d+(,(file|doc|docf):\d+)?$/', param('f'))) $src .= '&f=' . rawurlencode(param('f'));
?>
<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <?php include __DIR__ . '/inc/head.php'; ?>
    <style>html,body{margin:0;padding:0;height:100%;overflow:hidden;background:#fff;}</style>
</head>
<body>
<?php if ($name === ''): ?>
<div style="padding:20px;">頁面不存在</div>
<?php else: ?>
<div class="easyui-panel" fit="true" border="false" style="overflow:hidden;" href="<?php echo h($src); ?>"></div>
<?php endif; ?>
<script type="text/javascript">
    PM.init({csrf: '<?php echo csrf_token(); ?>', admin: <?php echo $admin ? 'true' : 'false'; ?>, userId: <?php echo (int)$user['id']; ?>, username: <?php echo js_json($user['username']); ?>, roleId: <?php echo (int)$user['role_id']; ?>});
    <?php if (!empty($_SESSION['pm_locked'])): ?>$(function(){ PM.lockShow(); });<?php endif; ?>
</script>
</body>
</html>

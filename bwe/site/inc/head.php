<title><?php echo h(site_name()); ?></title>
<script type="text/javascript">(function(){var s=Math.min(screen.width,screen.height),ua=navigator.userAgent,p=(s<600&&/Mobi|Android|iPhone|iPod|PMApp/i.test(ua))||s<480,v='';try{v=localStorage.getItem('pm_view')||'';}catch(e){}var d=document.documentElement;if(p)d.className+=' pm-phone';if(p&&v!=='pc'){d.className+=' pm-mobile';document.write('<meta name="viewport" content="width=device-width,initial-scale=1"/>');}})();</script>
<link href="favicon.ico" rel="SHORTCUT ICON"/>
<link rel="manifest" href="manifest.php"/>
<link rel="apple-touch-icon" href="resource/images/app/apple-touch-icon.png"/>
<meta name="apple-mobile-web-app-capable" content="yes"/>
<meta name="mobile-web-app-capable" content="yes"/>
<meta name="apple-mobile-web-app-title" content="<?php echo h(site_short_name()); ?>"/>
<meta name="theme-color" content="#1F5EA8"/>
<script type="text/javascript">appWebRoot = '';</script>
<link href="resource/js/bootstrap/css/bootstrap.css" rel="stylesheet" media="screen"/>
<link rel="stylesheet" href="resource/css/main.css" type="text/css"/>
<link rel="stylesheet" href="resource/js/ui/css/ui.css" type="text/css"/>
<link rel="stylesheet" href="resource/js/ui/css/icon.css" type="text/css"/>
<script type="text/javascript" src="resource/js/jquery/jquery-1.10.2.js"></script>
<script type="text/javascript" src="resource/js/jquery/jquery.cookie.js"></script>
<script type="text/javascript" src="resource/js/jquery/jquery-expand.js"></script>
<link href="resource/js/easyui-1.3.5/themes/icon.css" rel="stylesheet" type="text/css"/>
<link id="easyuiTheme" href="resource/js/easyui/themes/default/easyui.css" rel="stylesheet" type="text/css"/>
<script type="text/javascript" src="resource/js/easyui-1.3.5/jquery.easyui.min.js"></script>
<script type="text/javascript" src="resource/js/easyui-1.3.5/locale/easyui-lang-zh_CN.js"></script>
<link rel="stylesheet" href="resource/js/easyui-portal/portal.css" type="text/css"/>
<script type="text/javascript" src="resource/js/easyui-portal/jquery.portal.js"></script>
<script type="text/javascript">window.PMNativeMap = window.Map;</script>
<script src="resource/js/jsObject.Expand.js" type="text/javascript"></script>
<script type="text/javascript">/* jsObject.Expand.js 中的舊版 Map 會覆蓋瀏覽器內置 Map，導致 pdf.js 等組件出錯；舊版改名為 PMLegacyMap（系統中沒有使用） */ if (window.PMNativeMap && Map !== window.PMNativeMap) { window.PMLegacyMap = Map; Map = window.PMNativeMap; }</script>
<link rel="stylesheet" href="resource/js/zTree/zTreeStyle/zTreeStyle.css" type="text/css"/>
<script src="resource/js/zTree/jquery.ztree.all-3.5.min.js" type="text/javascript"></script>
<script src="resource/js/jquery.filestyle.js" type="text/javascript"></script>
<script src="resource/js/security/security.js"></script>
<script src="resource/js/json/json2.js"></script>
<script src="resource/js/ui/ui.queryFilter.js"></script>
<script type="text/javascript" src="resource/js/ui/ui.core.js"></script>
<script type="text/javascript" src="resource/js/ui/ui.navTab.js"></script>
<script type="text/javascript" src="resource/js/ui/ui.taskBar.js"></script>
<script type="text/javascript" src="resource/js/ui/ui.ajax.js"></script>
<script type="text/javascript" src="resource/js/ui/ui.database.js"></script>
<script type="text/javascript" src="resource/js/ui/plugins/zTree_plugin.js"></script>
<script type="text/javascript" src="resource/js/ui/ui.util.js"></script>
<script type="text/javascript" src="resource/js/ui/easyui.defaults.js"></script>
<script type="text/javascript" src="resource/js/ui/easyui.validate.js"></script>
<script type="text/javascript" src="resource/js/ui/ui.msg.js"></script>
<script type="text/javascript" src="resource/js/util.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/util.js'); ?>"></script>
<script type="text/javascript" src="resource/js/pm.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/pm.js'); ?>"></script>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.holiday.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/pm.holiday.js'); ?>"></script>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.gantt.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/pm.gantt.js'); ?>"></script>
<link rel="stylesheet" href="resource/css/pm.gantt.css?v=<?php echo @filemtime(__DIR__ . '/../resource/css/pm.gantt.css'); ?>" type="text/css"/>
<link rel="stylesheet" href="resource/css/pm.mobile.css?v=<?php echo @filemtime(__DIR__ . '/../resource/css/pm.mobile.css'); ?>" type="text/css"/>
<script type="text/javascript" src="resource/js/pm.mobile.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/pm.mobile.js'); ?>"></script>
<?php echo lang_script(); ?>
<script type="text/javascript" charset="utf-8" src="resource/js/pm.lang.js?v=<?php echo @filemtime(__DIR__ . '/../resource/js/pm.lang.js'); ?>"></script>

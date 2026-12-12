/* 手機排版：僅在 html.pm-mobile（窄屏手機）時生效，電腦版不受影響 */
(function ($) {
    var root = document.documentElement;
    var phone = /(^|\s)pm-phone(\s|$)/.test(root.className);
    var M = /(^|\s)pm-mobile(\s|$)/.test(root.className);
    window.PM_MOBILE = M;

    function setView(v) {
        try { localStorage.setItem('pm_view', v); } catch (e) {}
        location.reload();
    }
    window.PM_setView = setView;
    if (!M) {
        if (phone) $(function () {
            $('<a href="javascript:void(0)" class="pm-view-switch">手機版</a>').click(function () { setView('mobile'); }).appendTo('body');
        });
        return;
    }

    var vw = function () { return $(window).width(); };
    var vh = function () { return $(window).height(); };
    var GAP = 4;

    function fixWin(o) {
        if (typeof o.width === 'number' && o.width > vw() - GAP) o.width = vw() - GAP;
        if (typeof o.height === 'number' && o.height > vh() - GAP) o.height = vh() - GAP;
        if (typeof o.left === 'number' && o.left + (o.width || 0) > vw()) o.left = null;
        if (typeof o.top === 'number' && o.top > vh() - 60) o.top = null;
        return o;
    }
    function fixGrid(o) { if (o.fitColumns) o.fitColumns = false; return o; }

    function wrap(name, pre, post) {
        var orig = $.fn[name];
        if (!orig) return;
        var w = function (o, p) {
            var init = typeof o !== 'string';
            if (init && pre) o = pre($.extend({}, o || {}));
            var r = orig.call(this, o, p);
            if (init && post) this.each(function () { post($(this), orig); });
            return r;
        };
        $.extend(w, orig);
        $.fn[name] = w;
    }
    function postWin($el, orig) {
        var o;
        try { o = orig.call($el, 'options'); } catch (e) { return; }
        if (!o) return;
        var w = $el.closest('.panel').outerWidth() || o.width, h = $el.closest('.panel').outerHeight() || o.height;
        var nw = Math.min(typeof o.width === 'number' ? o.width : w, vw() - GAP);
        var nh = typeof o.height === 'number' ? Math.min(o.height, vh() - GAP) : null;
        if ((typeof o.width === 'number' && o.width > vw() - GAP) || (nh !== null && nh !== o.height) || w > vw() - GAP) {
            var sz = {width: nw};
            if (nh !== null) sz.height = nh;
            orig.call($el, 'resize', sz);
            orig.call($el, 'center');
        } else if (h > vh() - GAP) {
            orig.call($el, 'resize', {height: vh() - GAP});
            orig.call($el, 'center');
        }
    }
    $.each(['dialog', 'window'], function (i, n) { wrap(n, fixWin, postWin); });
    $.each(['datagrid', 'treegrid'], function (i, n) {
        wrap(n, fixGrid);
        var po = $.fn[n] && $.fn[n].parseOptions;
        if (po) $.fn[n].parseOptions = function (t) { return fixGrid(po.apply(this, arguments)); };
    });
    if ($.fn.datagrid && $.fn.datagrid.defaults) $.fn.datagrid.defaults.fitColumns = false;
    if ($.messager && $.messager.defaults) $.messager.defaults.width = Math.min($.messager.defaults.width || 300, vw() - 20);

    // 側欄（導航菜單等）默認收起，點菜單後自動收起
    function collapseSides(ctx) {
        $(ctx || 'body').find('.layout').addBack('.layout').each(function () {
            var $l = $(this);
            if ($l.data('pmMob') || $l.closest('.window').length) return;
            $l.data('pmMob', 1);
            $.each(['west', 'east'], function (i, r) {
                var p;
                try { p = $l.layout('panel', r); } catch (e) { return; }
                if (p && p.length && p.panel('options').width > vw() * 0.4) {
                    try { $l.layout('collapse', r); setTimeout(function () { try { $l.layout('resize'); } catch (e) {} }, 450); } catch (e) {}
                }
            });
        });
    }
    var oc = $.parser.onComplete;
    $.parser.onComplete = function (ctx) {
        if (oc) oc.apply(this, arguments);
        var c = ctx;
        setTimeout(function () { collapseSides(c); }, 0);
    };
    $(document).on('click', '.layout-panel-west .ul-menu a, .layout-panel-east .ul-menu a', function () {
        var $l = $(this).closest('.layout-panel').parent('.layout');
        setTimeout(function () { try { $l.layout('collapse', $l.find('>.layout-panel-west').length ? 'west' : 'east'); } catch (e) {} }, 80);
    });
    // 收起狀態下點擊側欄條即展開
    $(document).on('click', '.layout-expand-west .panel-body, .layout-expand-east .panel-body', function () {
        $(this).closest('.layout-expand').find('.panel-tool a').first().click();
    });

    $(function () {
        var $ub = $('#pm_user_btn');
        if ($ub.length) $ub.find('.l-btn-text').text($ub.attr('data-short'));
        var $menu = $('#layout_north_gryhMenu');
        if ($menu.length && $menu.menu) {
            $menu.menu('appendItem', {text: '切換電腦版', iconCls: 'icon-redo', onclick: function () { setView('pc'); }});
        }
        $(window).on('orientationchange', function () { setTimeout(function () { $('body').layout && $('#sy_layout').layout('resize'); }, 300); });
    });
})(jQuery);

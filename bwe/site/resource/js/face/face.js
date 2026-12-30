/** BWE 人臉打卡：face-api.js 本地模型、單人辨識、隨機活體挑戰、抓拍及語音提示 */
window.PMFace = (function () {
    var modelPromise = null;

    function loadLibrary(cfg) {
        return new Promise(function (resolve, reject) {
            if (window.faceapi) return resolve();
            $.ajax({url: cfg.library, dataType: 'script', cache: true}).done(function () { resolve(); }).fail(function () { reject(new Error('人臉辨識組件載入失敗')); });
        });
    }

    function models(cfg) {
        if (modelPromise) return modelPromise;
        modelPromise = loadLibrary(cfg).then(function () {
            return Promise.all([
                faceapi.nets.tinyFaceDetector.loadFromUri(cfg.models),
                faceapi.nets.faceLandmark68Net.loadFromUri(cfg.models),
                faceapi.nets.faceRecognitionNet.loadFromUri(cfg.models)
            ]);
        }).catch(function (e) {
            modelPromise = null;
            throw e;
        });
        return modelPromise;
    }

    function descriptorArray(d) { return Array.prototype.slice.call(d); }
    function pointDistance(a, b) { var x = a.x - b.x, y = a.y - b.y; return Math.sqrt(x * x + y * y); }
    function center(points) {
        var x = 0, y = 0;
        $.each(points, function (i, p) { x += p.x; y += p.y; });
        return {x: x / points.length, y: y / points.length};
    }
    function mouthRatio(mouth) {
        // 68 點模型：60/64 為內唇左右角，62/66、63/65 為內唇上下點。
        var width = pointDistance(mouth[12], mouth[16]);
        return width ? (pointDistance(mouth[14], mouth[18]) + pointDistance(mouth[15], mouth[17])) / (2 * width) : 0;
    }
    function faceMetrics(landmarks) {
        var left = landmarks.getLeftEye(), right = landmarks.getRightEye(), nose = landmarks.getNose(), mouth = landmarks.getMouth();
        var lc = center(left), rc = center(right), nc = center(nose.slice(0, 4));
        var eyeWidth = Math.max(1, pointDistance(lc, rc));
        return {mouth: mouthRatio(mouth), yaw: (nc.x - (lc.x + rc.x) / 2) / eyeWidth};
    }
    function detectorOptions() { return new faceapi.TinyFaceDetectorOptions({inputSize: 416, scoreThreshold: 0.35}); }

    function init(cfg) {
        var U = '#' + cfg.id, api = cfg.api, O = {config: {threshold: 80, liveness: 1}, profile: null, daily: null};
        var stream = null, running = false, runSeq = 0, $video = $(U + ' .pm-face-video'), video = $video[0];
        var rdg = U + '_rdg', udg = U + '_udg';

        function status(text, kind) {
            var colors = {ok: '#1a7f37', fail: '#c5221f', busy: '#1565c0', normal: '#333'};
            $(U + ' .pm-face-status').css({color: colors[kind || 'normal'], background: kind === 'fail' ? '#fff1f0' : (kind === 'ok' ? '#edf7ed' : '#f5f5f5')}).text(text);
        }
        function updateDaily(daily) {
            O.daily = daily || null;
            $(U + ' .pm-face-daily').text(daily ? daily.text : '正在讀取今天打卡狀態…');
            $.each(['in', 'out'], function (i, type) {
                var allowed = !!daily && (type === 'in' ? daily.can_in : daily.can_out);
                // 頁面初次執行時 EasyUI parser 尚未初始化按鈕，不可直接呼叫 enable/disable 方法。
                $(U + ' a[data-f=start][data-type=' + type + ']').linkbutton({disabled: !allowed});
            });
        }
        function voice(passed) {
            try {
                if (window.speechSynthesis && window.SpeechSynthesisUtterance) {
                    window.speechSynthesis.cancel();
                    var u = new SpeechSynthesisUtterance(passed ? '打卡通過' : '打卡失敗');
                    u.lang = 'zh-HK'; u.rate = 1; u.pitch = 1;
                    window.speechSynthesis.speak(u);
                    return;
                }
            } catch (e) {}
            try {
                var ac = new (window.AudioContext || window.webkitAudioContext)(), osc = ac.createOscillator(), gain = ac.createGain();
                osc.frequency.value = passed ? 880 : 220; gain.gain.value = 0.08; osc.connect(gain); gain.connect(ac.destination);
                osc.start(); osc.stop(ac.currentTime + (passed ? 0.18 : 0.45));
            } catch (e) {}
        }
        function stopCamera(showPlaceholder) {
            runSeq++; running = false;
            updateDaily(O.daily);
            if (stream) { $.each(stream.getTracks(), function (i, t) { t.stop(); }); stream = null; }
            $video.prop('srcObject', null);
            if (showPlaceholder !== false) $(U + ' .pm-face-placeholder').show().text('請先開啟攝像頭');
        }
        function openCamera(done) {
            if (stream) { if (done) done(); return; }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                status('此瀏覽器不支援攝像頭；請使用 HTTPS 及新版 Chrome / Edge', 'fail');
                return PM.alert('無法使用攝像頭。請確認以 HTTPS 開啟網站，並使用新版 Chrome 或 Edge。');
            }
            status('正在載入本地人臉模型及請求攝像頭權限…', 'busy');
            models(cfg).then(function () {
                return navigator.mediaDevices.getUserMedia({video: {facingMode: 'user', width: {ideal: 640}, height: {ideal: 480}}, audio: false});
            }).then(function (s) {
                stream = s; video.srcObject = s;
                $(U + ' .pm-face-placeholder').hide();
                var played = video.play();
                if (played && played.catch) played.catch(function () {});
                status('攝像頭已開啟，請保持正面並選擇「上班打卡」或「落班打卡」', 'normal');
                if (done) done();
            }).catch(function (e) {
                stopCamera();
                var msg = e && /Permission|NotAllowed/i.test(e.name || '') ? '攝像頭權限被拒絕，請在瀏覽器中允許後重試' : (e && e.message ? e.message : '無法開啟攝像頭');
                status(msg, 'fail'); PM.alert(msg);
            });
        }
        function snapshot() {
            if (!video.videoWidth || !video.videoHeight) return '';
            var scale = Math.min(1, 640 / video.videoWidth), c = document.createElement('canvas');
            c.width = Math.max(1, Math.round(video.videoWidth * scale)); c.height = Math.max(1, Math.round(video.videoHeight * scale));
            c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
            return c.toDataURL('image/jpeg', 0.82);
        }
        function showResult(res) {
            var score = res.similarity === null || res.similarity === undefined ? '無相似度' : '相似度 ' + Number(res.similarity).toFixed(2) + '%（閾值 ' + Number(res.threshold).toFixed(1) + '%）';
            var work = res.work_text ? '　工作時間 ' + res.work_text : '';
            status((res.msg || (res.passed ? '打卡通過' : '打卡失敗')) + '　' + score + work + (res.reason ? '　' + res.reason : ''), res.passed ? 'ok' : 'fail');
            if (res.daily) updateDaily(res.daily);
            voice(res.passed); PM.reload(rdg); loadOpts();
        }
        function submitAttempt(last, challenge, livePassed, frames, started, clientReason, clockType) {
            var fd = new FormData();
            if (last && last.descriptor) fd.append('descriptor', JSON.stringify(descriptorArray(last.descriptor)));
            fd.append('clock_type', clockType);
            fd.append('snapshot', snapshot());
            fd.append('client_reason', clientReason || '');
            if (challenge) {
                fd.append('challenge', challenge.token);
                fd.append('live', JSON.stringify({passed: !!livePassed, action: challenge.action, frames: frames, elapsed: (Date.now() - started) / 1000}));
            }
            status('正在保存抓拍及由伺服器核實結果…', 'busy');
            PM.post(api + '?act=clock', fd, showResult);
        }
        function recognize(challenge, clockType) {
            var seq = ++runSeq, started = Date.now(), frames = 0, stable = 0, baselineYaw = [], baselineMouth = [];
            var baseYaw = null, baseMouth = null, opened = false, turned = false, livePassed = !challenge, last = null;
            running = true; $(U + ' a[data-f=start]').linkbutton('disable');
            status(challenge ? '請先保持正面，準備活體檢測…' : '請保持正面，正在辨識…', 'busy');

            function finish(passed, reason) {
                if (seq !== runSeq) return;
                running = false; $(U + ' a[data-f=start]').linkbutton('disable');
                submitAttempt(last, challenge, passed, frames, started, reason || '', clockType);
            }
            function loop() {
                if (seq !== runSeq || !running || !stream) return;
                if (Date.now() - started > 25000) return finish(false, challenge ? '活體動作未完成或操作逾時' : '辨識逾時，請調整光線及人臉位置');
                faceapi.detectAllFaces(video, detectorOptions()).withFaceLandmarks().withFaceDescriptors().then(function (rows) {
                    if (seq !== runSeq || !running) return;
                    if (rows.length !== 1) {
                        stable = 0; last = null;
                        status(rows.length ? '畫面中只能保留一張人臉' : '未偵測到人臉，請靠近並調整光線', 'busy');
                        return;
                    }
                    var r = rows[0];
                    if (r.detection.box.width < 75 || r.detection.box.height < 75) {
                        stable = 0; last = null; status('人臉太小，請靠近攝像頭', 'busy'); return;
                    }
                    last = r; frames++; stable++;
                    var m = faceMetrics(r.landmarks);
                    if (challenge && baseYaw === null) {
                        baselineYaw.push(m.yaw); baselineMouth.push(m.mouth);
                        status(challenge.action === 'mouth' ? '請先閉口並保持正面（' + Math.min(baselineYaw.length, 5) + '/5）' : '請保持正面（' + Math.min(baselineYaw.length, 5) + '/5）', 'busy');
                        if (baselineYaw.length >= 5) {
                            baselineYaw.sort(function (a, b) { return a - b; }); baselineMouth.sort(function (a, b) { return a - b; });
                            baseYaw = baselineYaw[2]; baseMouth = baselineMouth[2];
                        }
                        return;
                    }
                    if (challenge && !livePassed) {
                        if (challenge.action === 'mouth') {
                            var openAt = Math.max(0.22, baseMouth + 0.10, baseMouth * 1.45);
                            var closeAt = Math.max(0.12, baseMouth + 0.035, baseMouth * 1.12);
                            if (!opened && m.mouth >= openAt) opened = true;
                            if (opened && m.mouth <= closeAt) livePassed = true;
                            status(opened ? '已檢測張口，請閉口' : challenge.text, 'busy');
                        } else {
                            var delta = m.yaw - baseYaw;
                            if (!turned && Math.abs(delta) >= 0.12) turned = true;
                            if (turned && Math.abs(delta) <= 0.075) livePassed = true;
                            status(turned ? '動作已檢測，請轉回正面' : challenge.text, 'busy');
                        }
                        if (!livePassed) return;
                    }
                    if (challenge) {
                        if (frames < 8 || Date.now() - started < 1500) { status('活體動作已完成，請保持正面…', 'busy'); return; }
                        return finish(true, '');
                    }
                    if (stable < 5) { status('正在穩定人臉畫面（' + stable + '/5）', 'busy'); return; }
                    finish(true, '');
                }).catch(function () {
                    if (seq === runSeq && running) status('人臉運算暫時失敗，正在重試…', 'busy');
                }).then(function () {
                    if (seq === runSeq && running) setTimeout(loop, 180);
                });
            }
            loop();
        }
        function start(clockType) {
            if (clockType !== 'in' && clockType !== 'out') return;
            if (!O.profile) return PM.alert('您尚未登記人像相片，請聯絡管理員在「人臉打卡 → 設置」中上傳。');
            if (running) return;
            if (!O.daily) { loadOpts(); return PM.alert('正在讀取今天打卡狀態，請稍後再試'); }
            if ((clockType === 'in' && !O.daily.can_in) || (clockType === 'out' && !O.daily.can_out)) {
                updateDaily(O.daily); return PM.alert(O.daily.text);
            }
            try { if (window.speechSynthesis) window.speechSynthesis.resume(); } catch (e) {}
            models(cfg).then(function () {
                if (!stream) return openCamera(function () { start(clockType); });
                if (O.config.liveness) {
                    PM.post(api + '?act=challenge', {}, function (ch) { recognize(ch, clockType); });
                } else recognize(null, clockType);
            }).catch(function () { status('人臉模型載入失敗，請檢查網絡後重試', 'fail'); });
        }

        PM.grid(rdg, {url: api + '?act=list', columns: [[
            {field: 'created_at', title: '日期時間', width: 145, align: 'center'},
            {field: 'clock_type_text', title: '打卡類型', width: 85, align: 'center'},
            {field: 'username', title: '帳號', width: 90, align: 'center'},
            {field: 'real_name', title: '姓名', width: 100},
            {field: 'result', title: '結果', width: 85, align: 'center', formatter: function (v) { return v === 'pass' ? '<span style="color:#1a7f37;font-weight:bold;">打卡通過</span>' : '<span style="color:#c5221f;font-weight:bold;">打卡失敗</span>'; }},
            {field: 'in_created_at', title: '上班時間', width: 145, align: 'center'},
            {field: 'work_text', title: '工作時間', width: 95, align: 'center'},
            {field: 'similarity', title: '相似度', width: 80, align: 'center', formatter: function (v) { return v === null || v === undefined ? '' : Number(v).toFixed(2) + '%'; }},
            {field: 'liveness', title: '活體檢測', width: 80, align: 'center', formatter: function (v, r) { return !+v ? '未啟用' : (+r.live_pass ? '<span style="color:#1a7f37">通過</span>' : '<span style="color:#c5221f">失敗</span>'); }},
            {field: 'capture_id', title: '現場抓拍', width: 100, align: 'center', formatter: function (v) { return v ? '<a href="api/file.php?id=' + (+v) + '" target="_blank"><img src="api/file.php?id=' + (+v) + '" style="width:72px;height:48px;object-fit:cover;border:1px solid #ccc;"/></a>' : '無'; }},
            {field: 'reason', title: '備註／失敗原因', width: 220},
            {field: 'ip', title: 'IP', width: 105, align: 'center'}
        ]]});

        function optsError(message) {
            var text = message + '，請刷新重試';
            $(U + ' .pm-face-profile').text(text);
            updateDaily(null);
            $(U + ' .pm-face-daily').text(text);
            PM.alert(text);
        }
        function loadOpts() {
            $.getJSON(api, {act: 'opts'}, function (o) {
                if (!o || !o.ok) return optsError(o && o.msg ? o.msg : '讀取人臉設置失敗');
                O = o;
                updateDaily(o.daily);
                var p = o.profile;
                $(U + ' .pm-face-profile').html(p ? '已登記人像：<a href="api/file.php?id=' + (+p.file_id) + '" target="_blank">查看相片</a>　更新：' + PM.esc(p.updated_at) : '<span style="color:#c5221f;">尚未登記人像，請聯絡管理員</span>');
                $(U + ' .pm-face-config').text('閾值 ' + Number(o.config.threshold).toFixed(1) + '%；活體檢測' + (+o.config.liveness ? '啟用' : '停用'));
                if (o.is_admin) {
                    $(U + '_cfg [name=threshold]').val(o.config.threshold);
                    $(U + '_cfg [name=liveness]').val(String(o.config.liveness));
                }
            }).fail(function (xhr) {
                if (xhr.status === 401) return PM.kick(xhr.responseJSON && xhr.responseJSON.msg);
                optsError('讀取人臉設置失敗（HTTP ' + (xhr.status || '網絡錯誤') + '）');
            });
        }

        function enroll(r) {
            var file = null, saving = false;
            var $d = $('<div style="padding:16px 22px;"/>').appendTo('body');
            var $f = $('<form onsubmit="return false;"/>').appendTo($d);
            $('<div class="alert alert-info"/>').text('用戶：' + (r.real_name || r.username) + '（' + r.username + '）。請選擇單人、正面、五官清晰的 JPG / PNG 相片，最大 8MB。').appendTo($f);
            var $input = $('<input type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" style="margin:12px 0;"/>').appendTo($f);
            var $preview = $('<div style="text-align:center;min-height:40px;color:#777;">選擇相片後會在本機建立人臉特徵，通過檢測才會上傳。</div>').appendTo($f);
            $input.on('change', function () {
                file = this.files && this.files[0] ? this.files[0] : null;
                $preview.text('正在預覽…');
                if (!file) return $preview.text('請選擇相片');
                var reader = new FileReader();
                reader.onload = function () {
                    $preview.empty();
                    var img = new Image();
                    img.onload = function () { $preview.empty().append(img); };
                    img.style.maxWidth = '260px'; img.style.maxHeight = '220px'; img.alt = '人像預覽'; img.src = reader.result;
                };
                reader.onerror = function () { $preview.text('相片讀取失敗'); };
                reader.readAsDataURL(file);
            });
            $d.dialog({title: r.has_profile ? '更換用戶人像' : '上傳用戶人像', width: 560, height: 440, modal: true, buttons: [
                {text: '檢測並保存', iconCls: 'icon-ok', handler: function () {
                    if (saving) return;
                    if (!file) return PM.alert('請先選擇人像相片');
                    saving = true; $preview.text('正在本機偵測單一人臉及建立特徵…');
                    models(cfg).then(function () {
                        var url = URL.createObjectURL(file), img = new Image();
                        img.onload = function () {
                            faceapi.detectAllFaces(img, detectorOptions()).withFaceLandmarks().withFaceDescriptors().then(function (rows) {
                                URL.revokeObjectURL(url);
                                if (rows.length !== 1) { saving = false; return PM.alert(rows.length ? '相片中有多張人臉，請更換單人相片' : '未偵測到清晰人臉，請更換正面相片'); }
                                if (rows[0].detection.box.width < 60 || rows[0].detection.box.height < 60) { saving = false; return PM.alert('人臉區域太小，請使用更清晰的大頭照'); }
                                var fd = new FormData(); fd.append('user_id', r.id); fd.append('f_photo[]', file); fd.append('descriptor', JSON.stringify(descriptorArray(rows[0].descriptor)));
                                $.ajax({url: api + '?act=enroll', type: 'POST', data: fd, dataType: 'json', processData: false, contentType: false}).always(function () {
                                    saving = false;
                                }).done(function (res) {
                                    if (res && res.ok) { PM.tip(res.msg); $d.dialog('close'); PM.reload(udg); loadOpts(); }
                                    else PM.alert(res && res.msg ? res.msg : '人像保存失敗');
                                }).fail(function (xhr) {
                                    if (xhr.status === 401) return PM.kick(xhr.responseJSON && xhr.responseJSON.msg);
                                    PM.alert(xhr.responseJSON && xhr.responseJSON.msg ? xhr.responseJSON.msg : '人像保存失敗（' + xhr.status + '）');
                                });
                            }).catch(function () { URL.revokeObjectURL(url); saving = false; PM.alert('人臉檢測失敗，請更換相片'); });
                        };
                        img.onerror = function () { URL.revokeObjectURL(url); saving = false; PM.alert('無法讀取相片內容'); };
                        img.src = url;
                    }).catch(function () { saving = false; PM.alert('人臉模型載入失敗，請稍後重試'); });
                }},
                {text: '取消', iconCls: 'icon-cancel', handler: function () { $d.dialog('close'); }}
            ], onClose: function () { $d.dialog('destroy'); }});
        }

        if (cfg.admin) {
            PM.grid(udg, {url: api + '?act=users', columns: [[
                {field: 'file_id', title: '人像', width: 70, align: 'center', formatter: function (v, r) { return v ? '<a href="api/file.php?id=' + (+v) + '" target="_blank"><img src="api/file.php?id=' + (+v) + '" style="width:45px;height:45px;object-fit:cover;border:1px solid #ccc;"/></a>' : '<span style="color:#c5221f">未登記</span>'; }},
                {field: 'username', title: '帳號', width: 100, align: 'center'},
                {field: 'real_name', title: '姓名', width: 100},
                {field: 'role_name', title: '角色', width: 100},
                {field: 'company', title: '單位', width: 150},
                {field: 'status', title: '狀態', width: 65, align: 'center', formatter: function (v) { return +v ? '啟用' : '<span style="color:#c5221f">停用</span>'; }},
                {field: 'profile_at', title: '人像更新時間', width: 145, align: 'center'},
                {field: 'log_count', title: '打卡記錄', width: 80, align: 'center'}
            ]]});
            $(U + '_tabs').on('click', 'a[data-s=config]', function () {
                var t = $(U + '_cfg [name=threshold]').val();
                PM.post(api + '?act=config_save', {threshold: t, liveness: $(U + '_cfg [name=liveness]').val()}, function () { loadOpts(); });
            });
            $(U + '_utb').on('click', 'a[data-u]', function () {
                var a = $(this).data('u');
                if (a === 'reload') { loadOpts(); return PM.reload(udg); }
                var r = PM.selected(udg); if (!r) return;
                if (a === 'enroll') return enroll(r);
                if (a === 'delete') {
                    if (!r.has_profile) return PM.alert('該用戶尚未登記人像');
                    PM.confirm('確定刪除「' + (r.real_name || r.username) + '」的登記人像嗎？歷史打卡記錄及抓拍會保留。', function () {
                        PM.post(api + '?act=delete_profile', {user_id: r.id}, function () { PM.reload(udg); loadOpts(); });
                    });
                }
            });
        }

        $(U).on('click', 'a[data-f]', function () {
            var a = $(this).data('f');
            if (a === 'camera') openCamera();
            else if (a === 'start') start($(this).attr('data-type'));
            else if (a === 'stop') { stopCamera(); status('攝像頭已關閉', 'normal'); }
        });
        $(U + '_rtb').on('click', 'a[data-r]', function () {
            var a = $(this).data('r');
            if (a === 'reload') return PM.reload(rdg);
            if (a === 'export') window.open(api + '?act=export&' + $(U + '_rtb form').serialize());
            if (a === 'delete' && cfg.admin) {
                var r = PM.selected(rdg); if (!r) return;
                var pairNote = r.clock_type === 'in' ? '如此上班記錄已配對落班，對應落班記錄及雙方抓拍也會一併刪除。' : '';
                PM.confirm('確定永久刪除「' + (r.real_name || r.username) + '」於 ' + r.created_at + ' 的' + r.clock_type_text + '記錄及現場抓拍嗎？此操作不可恢復。' + pairNote, function () {
                    PM.post(api + '?act=delete_log', {id: r.id}, function () { PM.reload(rdg); });
                });
            }
        });
        $(U + '_tabs').tabs({onSelect: function (title, index) { if (index !== 0) stopCamera(); }});
        $(U).closest('.panel-body').on('remove', function () { stopCamera(false); });
        updateDaily(null);
        loadOpts();
    }

    return {init: init, models: models, faceMetrics: faceMetrics};
})();

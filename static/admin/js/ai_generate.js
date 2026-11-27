//  AI 生成商品信息 — 独立 JS 模块
//  依赖：layui (layer, $), AI_API_BASE 全局变量

// ── 全局状态 ─────────────────────────────────
var aiGenLocked = false;   // 生成中锁定（仅当前标签页有效，多标签并发需后端加锁）
var aiPollTimer = null;

// AI_API_BASE 值为 /ApiAi/generate（含方法名），直接拼接方法名会拼成
// /ApiAi/generatedownloadImage 这类错误地址，故提取 /ApiAi/ 作为方法调用前缀
var AI_BASE = (typeof AI_API_BASE !== 'undefined' && AI_API_BASE)
    ? AI_API_BASE.replace(/\/[^\/]*$/, '/')
    : '';

// 各类型弹窗标题
var AI_TITLES = {
    name:      'AI生成商品名称',
    sellpoint: 'AI生成商品卖点',
    pic:       'AI生成商品主图',
    pics:      'AI生成商品图片组',
    video:     'AI生成商品视频'
};

// 生成依赖：生成某类型前必须先填写的字段
var AI_DEPENDENCIES = {
    sellpoint: {field: 'input[name="info[name]"]', label: '商品名称'},
    pic:       {field: 'input[name="info[name]"]', label: '商品名称'},
    pics:      {field: 'input[name="info[name]"]', label: '商品名称'},
    video:     {field: 'input[name="info[name]"]', label: '商品名称'},
    name:      null
};

// 轮询弹窗 HTML（固定结构，提取避免主流程被淹没）
var AI_TPL_POLLING =
    '<div style="text-align:center;padding:20px">' +
    '<i class="layui-icon layui-icon-loading layui-anim layui-anim-rotate layui-anim-loop" style="font-size:30px;"></i>' +
    '<p id="aiPollProgress" style="margin-top:10px;">已等待 0 秒…</p></div>';

// 是否文本类型（名称/卖点）
function isTextType(fieldType) {
    return fieldType === 'name' || fieldType === 'sellpoint';
}

// 设置单张图片到表单 + 预览
function setImageField(url, inputId, previewId) {
    $('#' + inputId).val(url);
    $('#' + previewId + ' img').attr('src', url).show();
    $('#' + previewId + ' .layui-imgbox-close').show();
}

// 批量启用/禁用所有 AI 按钮
function disableAllAiButtons(disabled) {
    $('[onclick*="aiGenerate"]').prop('disabled', disabled);
    if (disabled) {
        $('[onclick*="aiGenerate"]').addClass('layui-btn-disabled');
    } else {
        $('[onclick*="aiGenerate"]').removeClass('layui-btn-disabled');
    }
}

// 生成结束：解锁（幂等，可重复调用）
function aiGenComplete() {
    aiGenLocked = false;
    disableAllAiButtons(false);
}

// 获取当前商品ID
function getCurrentProid() {
    var proid = $('input[name="id"]').val();
    if (!proid) {
        var match = window.location.href.match(/[?&]id=(\d+)/);
        proid = match ? match[1] : 0;
    }
    return parseInt(proid, 10) || 0;
}

// 打开 iframe 弹窗（统一入口，关闭时自动解锁）
function openIframeDialog(title, url) {
    layer.open({
        type: 2,
        title: title,
        area: ['95%', '95%'],
        shadeClose: false,
        content: url,
        end: function() {
            aiGenComplete();
        }
    });
}

// 单字段生成
function aiGenerate(fieldType) {
    if (aiGenLocked) {
        layer.msg('正在生成中，请等待当前任务完成', {icon: 2});
        return;
    }

    // Token 余额检查（暂时只提示不拦截）
    var balance = parseInt($('#aiTokenBalance').text(), 10) || 0;
    var cost = parseInt($('[data-aitype="' + fieldType + '"]').data('aicost'), 10) || 0;
    if (cost > 0 && balance < cost) {
        // layer.msg('Token余额不足，请先购买AI流量包', {icon: 2, time: 3000});
        // return;
    }

    // 依赖检查
    var dep = AI_DEPENDENCIES[fieldType];
    if (dep && !$(dep.field).val()) {
        layer.msg('请先填写或生成「' + dep.label + '」', {icon: 0});
        return;
    }

    aiGenLocked = true;
    disableAllAiButtons(true);
    showAiPromptDialog(fieldType);
}

// 一键生成全部字段（调用AI智能体）
function aiGenerateAll() {
    if (aiGenLocked) {
        layer.msg('正在生成中，请等待', {icon: 2});
        return;
    }
    openIframeDialog(' 一键生成全部信息', AI_API_BASE.replace('ApiAi/', 'AiRefImage/generateAllDialog'));
}

// 提示词输入弹窗（iframe 加载独立页面）
function showAiPromptDialog(fieldType) {
    var url = AI_API_BASE.replace('ApiAi/generate', 'AiRefImage/promptDialog/fieldType/' + fieldType);
    openIframeDialog(AI_TITLES[fieldType] || 'AI生成', url);
}

// 构建结果预览 HTML（文本转义防XSS，图片URL校验协议）
function buildPreviewHtml(fieldType, value) {
    if (isTextType(fieldType)) {
        var safeText = $('<div>').text(value).html();
        return '<div style="padding:15px;font-size:15px;line-height:1.8;border:1px solid #e6e6e6;border-radius:4px;min-height:60px;background:#f9f9f9;">' + safeText + '</div>';
    }
    var urls = Array.isArray(value) ? value : [value];
    var html = '<div style="display:flex;flex-wrap:wrap;gap:10px;padding:10px;border:1px solid #e6e6e6;border-radius:4px;background:#f9f9f9;">';
    urls.forEach(function(url) {
        var safeUrl = (url && /^https?:\/\//i.test(url)) ? url : '';
        html += '<div style="width:150px;height:150px;overflow:hidden;border-radius:4px;border:1px solid #ddd;"><img src="' + safeUrl + '" style="width:100%;height:100%;object-fit:contain;" onerror="this.style.background=\'#eee\'"/></div>';
    });
    return html + '</div>';
}

// 结果确认弹窗
function showAiResultConfirm(fieldType, value, logId) {
    // 图片/视频类型：确认按钮传 {log_id} 由后端统一下载；文字类型：直接传文本
    var applyValue = (logId && !isTextType(fieldType))
        ? encodeURIComponent(JSON.stringify({log_id: logId}))
        : encodeURIComponent(JSON.stringify(value));

    var content =
        '<div style="padding:15px">' +
        '<div style="margin-bottom:10px;font-weight:bold;">AI已生成以下内容，请确认：</div>' +
        buildPreviewHtml(fieldType, value) +
        '<div style="text-align:center;margin-top:20px">' +
        '<button type="button" class="layui-btn" onclick="applyAiResult(\'' + fieldType + '\',\'' + applyValue + '\');layer.closeAll();">✓ 确认使用</button>' +
        '<button type="button" class="layui-btn layui-btn-primary" onclick="layer.closeAll();aiGenComplete();">✗ 放弃</button>' +
        '</div></div>';

    layer.open({
        type: 1,
        title: 'AI生成结果确认',
        area: ['550px', '380px'],
        shadeClose: false,
        content: content,
        end: function() {
            aiGenComplete();
        }
    });
}

// 单字段结果
function applyAiResult(fieldType, encodedValue) {
    var value = JSON.parse(decodeURIComponent(encodedValue));

    // log_id 驱动的统一下载（图片/视频通用）
    if (value && typeof value === 'object' && value.log_id) {
        downloadByLogId(value.log_id, fieldType, value.selected_indices || null);
        return;
    }

    // 文字类型直接填入表单
    if (fieldType === 'name') {
        $('input[name="info[name]"]').val(value);
    } else if (fieldType === 'sellpoint') {
        $('input[name="info[sellpoint]"]').val(value);
    }
    aiGenComplete();
}

// 一键生成结果（多字段）
function applyAiAllResult(encodedData) {
    var d = JSON.parse(decodeURIComponent(encodedData));

    // 填入名称、卖点
    if (d.name) $('input[name="info[name]"]').val(d.name);
    if (d.sellpoint) $('input[name="info[sellpoint]"]').val(d.sellpoint);

    // 填入图片（主图取第一张，图片组取全部）
    fillImages(d.images && d.images.main, 'pic', 'picPreview', true);
    fillImages(d.images && d.images.pics, 'pics', 'picList', false);

    // 启动异步任务轮询（视频 + 图片异步任务）
    var pollTasks = [];
    if (d.video && d.video.task_id) pollTasks.push(['video', d.video]);
    if (d.images && d.images.main && d.images.main.task_id && d.images.main.protocol === 'async') pollTasks.push(['pic', d.images.main]);
    if (d.images && d.images.pics && d.images.pics.task_id && d.images.pics.protocol === 'async') pollTasks.push(['pics', d.images.pics]);
    pollTasks.forEach(function(item) {
        startPolling(item[1].task_id, item[0], item[1].log_id || 0, 1);
    });

    dialog('已应用AI生成的全部内容', 1);
    aiGenComplete();
}

// 填充图片字段（applyAiAllResult 内部辅助）
function fillImages(imgData, inputId, previewId, isSingle) {
    if (!imgData) return;
    var urls = imgData.local_urls || imgData.urls || [];
    if (urls.length === 0) return;
    var target = isSingle ? [urls[0]] : urls;
    $('#' + inputId).val(target.join(','));
    if (isSingle) {
        setImageField(urls[0], inputId, previewId);
    } else {
        refreshPicPreview(inputId, previewId, target);
    }
}

//  异步轮询
function startPolling(taskId, fieldType, logId, count) {
    var elapsed = 0;
    var maxWait = (fieldType === 'video') ? 120 : 60;

    var pollDialog = layer.open({
        type: 1,
        title: 'AI生成中…',
        area: ['400px', '150px'],
        shadeClose: false,
        closeBtn: false,
        content: AI_TPL_POLLING
    });

    aiPollTimer = setInterval(function() {
        elapsed += 2;
        if (elapsed > maxWait) {
            clearInterval(aiPollTimer);
            layer.close(pollDialog);
            dialog('生成超时，请稍后重试', 0);
            aiGenComplete();
            return;
        }
        $('#aiPollProgress').text('已等待 ' + elapsed + ' 秒…');

        $.post(AI_BASE + 'queryTask', {
            task_id: taskId,
            type: fieldType,
            log_id: logId
        }, function(res) {
            if (res.status == 1 && res.task_status === 'SUCCEEDED') {
                clearInterval(aiPollTimer);
                layer.close(pollDialog);
                var urls = (res.data && res.data.localUrls) || [];
                showAiResultConfirm(fieldType, urls.length ? urls : (res.data.urls || []), logId);
            } else if (res.status == 0 || res.task_status === 'FAILED') {
                clearInterval(aiPollTimer);
                layer.close(pollDialog);
                dialog(res.msg || '生成失败', 0);
                aiGenComplete();
            }
            // PENDING → 继续等待
        }, 'json').fail(function() {
            clearInterval(aiPollTimer);
            layer.close(pollDialog);
            dialog('轮询请求失败', 0);
            aiGenComplete();
        });
    }, 2000);
}

// 通过 log_id 统一下载 AI 生成的图片/视频到本地（不再区分单张/多张，由后端处理）
// 下载成功后按 fieldType 填入对应表单字段：pic→主图(取第1张)、pics→图片组(全部)、video→视频(取第1个)
// selectedIndices: 用户在多图中勾选的索引（与 ai_log.result_urls 同序），为空则应用全部结果
function downloadByLogId(logId, fieldType, selectedIndices) {
    var loadIndex = layer.load(1);
    $.post(AI_BASE + 'downloadImage', {log_id: logId}, function(res) {
        layer.close(loadIndex);
        if (res.status == 1 && res.data && res.data.localPaths && res.data.localPaths.length) {
            var localPaths = res.data.localPaths;

            // 只应用用户勾选的图片（按索引过滤）
            if (selectedIndices && selectedIndices.length > 0) {
                var filtered = [];
                selectedIndices.forEach(function(idx) {
                    if (idx < localPaths.length) filtered.push(localPaths[idx]);
                });
                if (filtered.length > 0) localPaths = filtered;
            }

            switch (fieldType) {
                case 'pic':
                    setImageField(localPaths[0], 'pic', 'picPreview');
                    break;
                case 'pics':
                    // 追加到已有图片组，不替换（避免误删原有图片）
                    var existing = $('#' + 'pics').val();
                    var existingPaths = existing ? existing.split(',').filter(function(p) { return p; }) : [];
                    var merged = existingPaths.concat(localPaths);
                    $('#' + 'pics').val(merged.join(','));
                    refreshPicPreview('pics', 'picList', merged);
                    break;
                case 'video':
                    if (localPaths[0]) $('input[name="info[video]"]').val(localPaths[0]);
                    break;
            }
            dialog('AI生成内容已应用', 1);
        } else {
            dialog(res.msg || '下载失败', 0);
        }
        aiGenComplete();
    }, 'json').fail(function() {
        layer.close(loadIndex);
        dialog('下载请求失败', 0);
        aiGenComplete();
    });
}

// 刷新图片预览区域
function refreshPicPreview(inputId, previewId, paths) {
    var container = $('#' + previewId);
    container.empty();
    paths.forEach(function(path) {
        container.append(
            '<div class="layui-imgbox">' +
            '<a class="layui-imgbox-close" href="javascript:void(0)" onclick="$(this).parent().remove();getpicsval(\'' + inputId + '\',\'' + previewId + '\')" title="删除"><i class="layui-icon layui-icon-close-fill-opaque"></i></a>' +
            '<span class="layui-imgbox-img"><img src="' + path + '" onclick="preview(this)"></span>' +
            '</div>'
        );
    });
}

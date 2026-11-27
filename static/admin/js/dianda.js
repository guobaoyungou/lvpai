//开关 radio联动下方div显示隐藏
layui.form.on('radio(diandaSwitch)', function(data){
    // console.log(data.elem.name);
    if(data.value == '1'){
        $("div[diandaSwitch='"+data.elem.name+"']").show();
    }else{
        $("div[diandaSwitch='"+data.elem.name+"']").hide();
    }
})

//多开关切换 radio联动下方div显示隐藏，1,2,3等多个
layui.form.on('radio(diandaSwitchMulti)', function(data){
    // console.log(data.elem.name);
    // console.log(data.value);
    $("div[diandaSwitchMulti='"+data.elem.name+"']").hide();
    $("div[diandaSwitchMulti='"+data.elem.name+"'][data-val='"+data.value+"']").show();
})

//全局回车搜索
document.onkeydown=function(event){
    var e = event || window.event || arguments.callee.caller.arguments[0];
    if(e && e.keyCode==13){
        if(!$(".layui-layer-shade").length){ //有弹窗不能搜索
            //焦点在表格分页跳页输入框时回车应为跳页，不触发搜索
            if($(e.target).is('.layui-laypage input')) return;
            $(".layuiadmin-button-btn").click();
        }
    }
}

//阻止回车出现多个弹窗
$('body').off('click').on('click','button',function () {
    $(this).blur();
});

//重置
layui.use(['form','jquery'], function() {
    var form = layui.form;
    var $ = layui.$;
    // 搜索选项最多显示5个，不超过5个全部展示，超出部分收进"更多筛选"
    (function(){
        var $form = $('.layui-form-search');
        if(!$form.length) return;
        // 搜索按钮所在行（含 lay-submit 查询按钮），始终显示
        var $btnInline = $form.children('.layui-inline').filter(function(){
            return $(this).find('[lay-submit]').length > 0;
        }).first();
        // 可见筛选项（排除隐藏项与搜索按钮行）
        var $items = $form.children('.layui-inline').filter(function(){
            if($btnInline.length && this === $btnInline[0]) return false;
            return $(this).is(':visible');
        });
        if($items.length > 5){
            $items.slice(5).addClass('filter-more-item').hide();
            var $more = $('<div class="layui-inline"><div class="filter-more">更多筛选<i class="layui-icon layui-icon-down" style="margin-left:4px;"></i></div></div>');
            if($btnInline.length){
                $btnInline.before($more);
            }else{
                $form.append($more);
            }
            $more.find('.filter-more').on('click', function(){
                var $btn = $(this);
                if($form.children('.filter-more-item').is(':visible')){
                    $form.children('.filter-more-item').hide();
                    $btn.html('更多筛选<i class="layui-icon layui-icon-down" style="margin-left:4px;"></i>');
                }else{
                    $form.children('.filter-more-item').show();
                    $btn.html('收起筛选<i class="layui-icon layui-icon-up" style="margin-left:4px;"></i>');
                }
            });
        }
    })();

    $('#resetBtn').off('click').on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();

        // 清空表单元素
        var $form = $('.search-form-reset');
        $form.find('input').val(''); // 清空所有输入框
        $form.find('select').prop('selectedIndex', 0); // 下拉框强制选第一个
        form.render(); // 刷新Layui表单

        return false;
    });

    // 立减金额范围校验：最小值、最大值都必填且大于0，最大值不小于最小值
    form.verify({
        moneyRange: function(value, item){
            var minName = $(item).attr('name');
            var $form = $(item).closest('form');
            var $minInput = $form.find('input[name="info[money_min]"]');
            var $maxInput = $form.find('input[name="info[money_max]"]');
            if(!$minInput.length || !$maxInput.length) return;
            var money_min = $.trim($minInput.val());
            var money_max = $.trim($maxInput.val());
            if(money_min === '' || money_max === '') return '请填写完整的立减金额范围，最小值和最大值都必填';
            if(isNaN(money_min) || isNaN(money_max)) return '立减金额范围只能填写数字';
            money_min = parseFloat(money_min);
            money_max = parseFloat(money_max);
            if(money_min <= 0 || money_max <= 0) return '立减金额最小值和最大值都必须大于0';
            if(money_min > money_max) return '立减金额最小值不能大于最大值';
        }
    });
});


/*操作按钮显示更多*/
function showmore(max){
    max = max || 4;//默认显示 4 个按钮，超出折叠进「更多」；传参可覆盖
    $(".layui-table-body td[data-field='operation']").each(function(){
        var $btns = $(this).find('.table-btn');
        // console.log($btns.length);
        if($btns.length > max){
            var $moreHtml = $('<span class="more-btn-wrap"><span class="more-btn">更多 </span><i class="layui-icon layui-icon-right" style="font-size:12px; color:#1456f0;"></i><div class="more-btns"></div></span>');
            $btns.slice(max).appendTo($moreHtml.find('.more-btns'));
            $moreHtml.insertAfter($btns.eq(max-1));
        }
    });
    //下拉用 position:fixed 脱离表格滚动容器，hover 时按按钮位置定位，避免被裁剪/挤出滚动条
    $(".layui-table-body td[data-field='operation'] .more-btn-wrap").off('mouseenter.morebtn').on('mouseenter.morebtn', function(){
        var $wrap = $(this);
        var $btns = $wrap.find('.more-btns');
        var $btn = $wrap.find('.more-btn');
        var rect = ($btn.length ? $btn[0] : this).getBoundingClientRect();//以「更多」按钮为基准，紧贴不留空隙，避免鼠标移动途中 hover 断开
        var h = $btns.outerHeight();
        var top = rect.bottom;
        if(top + h > $(window).height()) top = rect.top - h;//下方放不下就向上弹
        $btns.css({top: Math.max(5, top), left: rect.left});
    });
}

/* public image preview: arg = string url | array of urls | DOM element with data-pics/data-index; idx = start index (default 0) */
function imagePreview(arg, idx){
	var pics;
	if(typeof arg === 'string'){ pics = [arg]; }
	else if(arg && typeof arg === 'object' && typeof arg.getAttribute === 'function'){ pics = JSON.parse(arg.getAttribute('data-pics')); idx = parseInt(arg.getAttribute('data-index')); }
	else { pics = arg; }
	if(typeof idx === 'undefined' || idx === null || isNaN(parseInt(idx))){ idx = 0; } else { idx = parseInt(idx); }
	if(idx < 0) idx = 0; if(idx > pics.length-1) idx = pics.length-1;
	var winW = 640, winH = 560, barH = 44;
	var content = '<style>#refundpicBox{scrollbar-width:none;-ms-overflow-style:none}#refundpicBox::-webkit-scrollbar{display:none}.refundpicskin .layui-layer-content{overflow:hidden}</style>';
	content += '<div id="refundpicBox" style="position:relative;width:'+winW+'px;height:'+winH+'px;overflow:hidden;background:#fff;display:flex;align-items:center;justify-content:center">';
	content += '<img id="refundpicImg" src="'+pics[idx]+'" style="max-width:100%;max-height:100%;display:block">';
	if(pics.length > 1){
		content += '<a id="refundpicBigPrev" href="javascript:;" class="layui-icon" style="position:absolute;left:0;top:50%;margin-top:-32px;width:44px;height:64px;line-height:64px;text-align:center;font-size:30px;color:#fff;background:rgba(0,0,0,.3);cursor:pointer;border-radius:0 4px 4px 0;visibility:'+(idx==0?'hidden':'visible')+'">&#xe603;</a>';
		content += '<a id="refundpicBigNext" href="javascript:;" class="layui-icon" style="position:absolute;right:0;top:50%;margin-top:-32px;width:44px;height:64px;line-height:64px;text-align:center;font-size:30px;color:#fff;background:rgba(0,0,0,.3);cursor:pointer;border-radius:4px 0 0 4px;visibility:'+(idx==pics.length-1?'hidden':'visible')+'">&#xe602;</a>';
	}
	content += '</div>';
	content += '<div id="refundpicBar" style="position:relative;height:'+barH+'px;display:flex;align-items:center;justify-content:center;background:#f7f7f7;border-top:1px solid #eee;user-select:none;white-space:nowrap">';
	if(pics.length > 1){
		content += '<span id="refundpicPrev" class="layui-icon" style="width:40px;height:'+barH+'px;line-height:'+barH+'px;text-align:center;cursor:pointer;color:#333;font-size:18px">&#xe603;</span>';
		content += '<span id="refundpicNum" style="min-width:46px;text-align:center;color:#666;font-size:13px">'+(idx+1)+'/'+pics.length+'</span>';
		content += '<span id="refundpicNext" class="layui-icon" style="width:40px;height:'+barH+'px;line-height:'+barH+'px;text-align:center;cursor:pointer;color:#333;font-size:18px">&#xe602;</span>';
		content += '<span style="width:1px;height:20px;background:#ddd;margin:0 12px"></span>';
	}
	content += '<a id="refundpicOrig" href="javascript:;" style="padding:0 12px;color:#01AAED;font-size:13px">查看原图</a>';
	content += '<a id="refundpicRatio" href="javascript:;" style="padding:0 12px;color:#01AAED;font-size:13px">1:1展示</a>';
	content += '</div>';
	layer.open({type:1,title:false,skin:'refundpicskin',area:[winW+'px',(winH+barH)+'px'],shadeClose:true,resize:false,content:content});
	var isOrig = false;
	$('#refundpicOrig').on('click',function(){ window.open(pics[idx]); });
	$('#refundpicRatio').on('click',function(){
		isOrig = !isOrig;
		var img = $('#refundpicImg');
		if(isOrig){
			img.css({'max-width':'none','max-height':'none'});
			$('#refundpicBox').css('overflow','auto');
			$(this).text('适应窗口').css('color','#ff5722');
		}else{
			img.css({'max-width':'100%','max-height':'100%'});
			$('#refundpicBox').css('overflow','hidden');
			$(this).text('1:1展示').css('color','#01AAED');
		}
	});
	if(pics.length > 1){
		var goRefundpic = function(step){
			if(step < 0 && idx > 0) idx--;
			if(step > 0 && idx < pics.length-1) idx++;
			$('#refundpicImg').attr('src', pics[idx]);
			$('#refundpicNum').text((idx+1)+'/'+pics.length);
			$('#refundpicPrev,#refundpicBigPrev').css('visibility', idx==0?'hidden':'visible');
			$('#refundpicNext,#refundpicBigNext').css('visibility', idx==pics.length-1?'hidden':'visible');
			if(isOrig){
				isOrig = false;
				$('#refundpicImg').css({'max-width':'100%','max-height':'100%'});
				$('#refundpicBox').css('overflow','hidden');
				$('#refundpicRatio').text('1:1展示').css('color','#01AAED');
			}
		};
		$('#refundpicPrev').on('click',function(){ goRefundpic(-1); });
		$('#refundpicNext').on('click',function(){ goRefundpic(1); });
		$('#refundpicBigPrev').on('click',function(){ goRefundpic(-1); });
		$('#refundpicBigNext').on('click',function(){ goRefundpic(1); });
	}
}

/* HTML 转义：拼接带用户可控内容的 HTML 前统一调用，防止后台存储型 XSS */
function escapeHtml(s){
	if(s === null || s === undefined) return '';
	return String(s).replace(/[&<>"']/g, function(c){
		return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
	});
}

/* 订单/列表「用户信息」列统一格式：头像 + 昵称 + 会员ID（会员ID为灰色小字，与商城订单列表一致）
   d：行数据（需含 headimg / nickname，可选 mid），可选 m_remark
   memberText：会员文字，可配置，默认「会员」
   showMid：是否显示会员ID，传 false 不显示；行数据没有会员ID 时也不显示
   fields：字段名覆盖，可选，默认 {headimg:'headimg', nickname:'nickname', mid:'mid', remark:'m_remark'}，推荐人等传 {headimg:'pheadimg', nickname:'pnickname', mid:'pid'} */
function orderUserCellHtml(d, memberText, showMid, fields){
	var f = fields || {};
	var headimgKey = f.headimg || 'headimg';
	var nicknameKey = f.nickname || 'nickname';
	var midKey = f.mid || 'mid';
	var remarkKey = f.remark || 'm_remark';
	var html = '<div class="user-info">';
	if(d[headimgKey]) html += '<img class="headimg" src="'+escapeHtml(d[headimgKey])+'" />';
	if(d[nicknameKey]) html += '<div class="nickname">'+escapeHtml(d[nicknameKey])+'</div>';
	html += '</div>';
	if(showMid !== false && d[midKey]) html += '<div class="order-gray-text">'+escapeHtml(memberText||'会员')+'ID：'+escapeHtml(d[midKey])+'</div>';
	if(d[remarkKey]) html += '<div><span style="color:#f55">'+escapeHtml(d[remarkKey])+'</span></div>';
	return html;
}

/* 列表页「图片」列统一格式：缩略图（table-imgbox 固定 50x50）
   pic：图片地址
   preview：传 true 时点击图片可预览大图，不传则无点击行为 */
function tableImgCellHtml(pic, preview){
	if(!pic) return '';
	var onclick = preview ? ' onclick="preview(this)"' : '';
	return '<div class="table-imgbox"><img src="'+pic+'"'+onclick+'/></div>';
}

/*列表页「批量删除」按钮统一文案：datadel(0) 的语义是删除选中项，模板里文案为「删除」的一并规范为「批量删除」*/
$(function(){
	$('button[onclick*="datadel(0)"]').each(function(){
		var $btn = $(this);
		if($.trim($btn.text()) === '删除'){
			$btn.text('批量删除');
		}
	});
});

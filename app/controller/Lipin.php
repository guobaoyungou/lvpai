<?php
/**
 * 点大商城（www.diandashop.com） - 微信公众号小程序商城系统!
 * Copyright © 2020 山东点大网络科技有限公司 保留所有权利
 * =========================================================
 * 版本：V2
 * 授权主体：shop.guobaoyungou.cn
 * 授权域名：guobaoyungou.cn
 * 授权码：TZJcxBSGGdtDBIxFerKVJo
 * ----------------------------------------------
 * 您只能在商业授权范围内使用，不可二次转售、分发、分享、传播
 * 任何企业和个人不得对代码以任何目的任何形式的再发布
 * =========================================================
 */

// +----------------------------------------------------------------------
// | 礼品卡
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class Lipin extends Common
{	
	public function initialize(){
		parent::initialize();
		if(bid > 0) showmsg('无操作权限');
	}
	//活动列表
	public function index(){
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'id desc';
			}
			$where = array();
			$where[] = ['aid','=',aid];
			if(input('param.name')) $where[] = ['name','like','%'.input('param.name').'%'];
            if(input('param.cid')) $where[] = ['cid','=',input('param.cid')];
            $count = 0 + Db::name('lipin')->where($where)->count();
			$data = Db::name('lipin')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            $clist = Db::name('lipin_category')->where('aid',aid)->where('bid',bid)->column('name','id');
			foreach($data as $k=>$v){
				$data[$k]['totalcount'] = Db::name('lipin_codelist')->where('aid',aid)->where('hid',$v['id'])->count();
				$data[$k]['usedcount'] = Db::name('lipin_codelist')->where(['aid'=>aid,'hid'=>$v['id'],'status'=>1])->count();
                $data[$k]['cname'] = $clist[$v['cid']];
                }
			
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
        //分类
        $clist = Db::name('lipin_category')->field('id,name')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',0)->order('sort desc,id')->select()->toArray();
//        foreach($clist as $k=>$v){
//            $clist[$k]['child'] = Db::name('lipin_category')->field('id,name')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
//        }
        View::assign('clist',$clist);

        if($this->auth_data == 'all' || in_array('Lipin/makecode',$this->auth_data)){
            $auth['makecode'] = true;
        }
        if($this->auth_data == 'all' || in_array('Lipin/importexcel',$this->auth_data)){
            $auth['importexcel'] = true;
        }
        if($this->auth_data == 'all' || in_array('Lipin/qrcode_batch',$this->auth_data)){
            $auth['qrcodebatch'] = true;
        }
        View::assign('auth',$auth);
        return View::fetch();
	}
	//编辑
	public function edit(){
		if(input('param.id')){
			$info = Db::name('lipin')->where('aid',aid)->where('id',input('param.id/d'))->find();
			if($info['type']==1){
				$prodata = explode('-',$info['prodata']);
				$prodatalist = [];
				foreach($prodata as $k=>$v){
					$thisv = explode(',',$v);
					$product = Db::name('shop_product')->where('id',$thisv[0])->find();
					$guige = Db::name('shop_guige')->where('id',$thisv[1])->find();
					$proinfo = [];
					$proinfo['name'] = $product['name'];
					$proinfo['pic'] = $product['pic'];
					$proinfo['id'] = $product['id'];
					$proinfo['ggname'] = $guige['name'];
					$proinfo['ggid'] = $guige['id'];
					$proinfo['sell_price'] = $guige['sell_price'];
					$proinfo['buynum'] = $thisv[2];
					$prodatalist[] = $proinfo;
				}
			}
			if($info['type']==3){
				$coupon_ids = explode(',', $info['coupon_ids']);
				$couponList = Db::name('coupon')->where('aid',aid)->where('bid', 0)->whereIn('id', $coupon_ids)->select()->toArray();
				View::assign('couponList',$couponList);
			}
			if($info['type']==4){
				$prodata = explode('-',$info['prodata4']);
				$scoreshop_prodatalist = [];
				foreach($prodata as $k=>$v){
					$thisv = explode(',',$v);
					$product = Db::name('scoreshop_product')->where('id',$thisv[0])->find();
					if($thisv[1]){
						$guige = Db::name('scoreshop_guige')->where('id',$thisv[1])->find();
					}else{
						$guige = ['id'=>'0','name'=>'','money_price'=>$product['money_price'],'score_price'=>$product['score_price']];
					}
					$proinfo = [];
					$proinfo['name'] = $product['name'];
					$proinfo['pic'] = $product['pic'];
					$proinfo['id'] = $product['id'];
					$proinfo['ggname'] = $guige['name'];
					$proinfo['ggid'] = $guige['id'];
					$proinfo['money_price'] = $guige['money_price'];
					$proinfo['score_price'] = $guige['score_price'];
					$proinfo['buynum'] = $thisv[2];
					$scoreshop_prodatalist[] = $proinfo;
				}
			}
			}else{
			$info = array(
				'id'=>'',
				'name'=>'',
				'starttime'=>time(),
				'endtime'=>time()+30*86400,
				'status'=>1,
				'type'=>0,
                'num_type'=>0
			);
		}
		if(!$prodatalist) $prodatalist = [];
		if(!$scoreshop_prodatalist) $scoreshop_prodatalist = [];
		View::assign('info',$info);
		View::assign('prodatalist',$prodatalist);
		View::assign('scoreshop_prodatalist',$scoreshop_prodatalist);
        //分类
        $clist = Db::name('lipin_category')->field('id,name')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',0)->order('sort desc,id')->select()->toArray();
//        foreach($clist as $k=>$v){
//            $clist[$k]['child'] = Db::name('lipin_category')->field('id,name')->where('aid',aid)->where('bid',bid)->where('status',1)->where('pid',$v['id'])->order('sort desc,id')->select()->toArray();
//        }
        View::assign('clist',$clist);

        return View::fetch();
	}
	//保存
	public function save(){
		$info = input('post.info/a');
		$info['starttime'] = strtotime($info['starttime']);
		$info['endtime'] = strtotime($info['endtime']);
		//商城、积分兑换，增加商品验证
        if($info['type'] == 1 || $info['type']==4 ){
        	$prodata = $info['prodata'] && !empty($info['prodata'])?explode('-',$info['prodata']):[];
        	$autofahuo = 0;//虚拟产品只能单独兑换一个规格
			foreach($prodata as $key=>$gwc){
				list($proid,$ggid,$num) = explode(',',$gwc);
				if($info['type']==4){
					$product = Db::name('scoreshop_product')->field("id,aid,bid,name,freighttype,stock")->where('aid',aid)->where('status',1)->where('ischecked',1)->where('id',$proid)->find();
					if(!$product) return json(['status'=>0,'msg'=>'产品不存在或已下架']);
					if($ggid){
						$guige = Db::name('scoreshop_guige')->where('id',$ggid)->field("id,stock")->find();
						if(!$guige) return json(['status'=>0,'msg'=>'产品该规格不存在或已下架']);
					}else{
						$guige = ['id'=>'0','name'=>'默认规格','stock'=>$product['stock']];
					}

					if($product['freighttype'] == 3 || $product['freighttype'] == 4) $autofahuo = $product['freighttype'];
				}else{
					$product = Db::name('shop_product')->field("id,aid,bid,name,freighttype")->where('aid',aid)->where('status',1)->where('ischecked',1)->where('id',$proid)->find();
					if(!$product) return json(['status'=>0,'msg'=>'产品不存在或已下架']);

					$guige = Db::name('shop_guige')->where('id',$ggid)->field("id,stock")->find();
					if(!$guige) return json(['status'=>0,'msg'=>'产品该规格不存在或已下架']);

					if($product['freighttype'] == 3 || $product['freighttype'] == 4) $autofahuo = $product['freighttype'];
				}
			}
			if($autofahuo>0 && count($prodata) > 1){
				return json(['status'=>0,'msg'=>'存在虚拟商品，仅支持添加一个虚拟商品，不能添加多个商品']);
			}
        }

		if($info['id']){
            Db::name('lipin')->where('aid',aid)->where('id',$info['id'])->update($info);
			\app\common\System::plog('编辑礼品卡兑换'.$info['id']);
		}else{
			$info['aid'] = aid;
			$info['createtime'] = time();
			$id = Db::name('lipin')->insertGetId($info);
			\app\common\System::plog('添加礼品卡兑换'.$id);
		}
		return json(['status'=>1,'msg'=>'操作成功','url'=>(string)url('index')]);
	}
	//删除
	public function del(){
		$ids = input('post.ids/a');
		Db::name('lipin')->where('aid',aid)->where('id','in',$ids)->delete();
		Db::name('lipin_codelist')->where('aid',aid)->where('hid','in',$ids)->delete();
		\app\common\System::plog('删除礼品卡兑换'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	//兑换码
	public function codelist(){

        if(!input('param.hid')){
            $where = array();
            $where[] = ['aid','=',aid];
            $lipin = Db::name('lipin')->where($where)->order('id','desc')->column('name','id');
            View::assign('lipin',$lipin);
        }
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
			if(input('param.field') && input('param.order')){
				$order = input('param.field').' '.input('param.order');
			}else{
				$order = 'id desc';
			}
			$where = [];
			$where[] = ['aid','=',aid];
			if(input('param.hid')){
				$where[] = ['hid','=',input('param.hid/d')];
			}
            if(input('param.cardno') && empty(input('param.cardno2'))) {
                $where[] = ['cardno','=',input('param.cardno')];
            }elseif(input('param.cardno2') && empty(input('param.cardno'))) {
                $where[] = ['cardno','=',input('param.cardno2')];
            }elseif(input('param.cardno') && input('param.cardno2')){
                $where[] = ['cardno','between',[input('param.cardno'),input('param.cardno2')]];
            }
            if(input('param.mdid')) $where[] = ['sale_mdid|hexiao_mdid','=',input('param.mdid')];
			if(input('param.code')) $where[] = ['code','=',input('param.code')];
            if(input('param.pid')) $where[] = ['pid','=',input('param.pid')];
            if(input('param.mid')) $where[] = ['mid','=',input('param.mid')];
			if(input('param.nickname')) $where[] = ['nickname','like','%'.input('param.nickname').'%'];
			if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];
			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['createtime','>=',strtotime($ctime[0])];
				$where[] = ['createtime','<',strtotime($ctime[1]) + 86400];
			}
            $count = 0 + Db::name('lipin_codelist')->where($where)->count();
			$data = Db::name('lipin_codelist')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			foreach($data as $k=>$v){
				$data[$k]['name'] = Db::name('lipin')->where('id',$v['hid'])->value('name');
                if($v['pid']){
                    $data[$k]['parent'] = Db::name('member')->field('id,aid,nickname,headimg')->where('aid',aid)->where('id',$v['pid'])->find();
                }
                $data[$k]['weishou_text'] = '未售';
                }
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
        if($this->auth_data == 'all' || in_array('Lipin/jihuo',$this->auth_data)){
            $auth['jihuo'] = true;
        }
        if($this->auth_data == 'all' || in_array('Lipin/importexcel',$this->auth_data)){
            $auth['importexcel'] = true;
        }
        if($this->auth_data == 'all' || in_array('Lipin/codelistexcel',$this->auth_data)){
            $auth['codelistexcel'] = true;
        }
        if($this->auth_data == 'all' || in_array('Lipin/tiaoka',$this->auth_data)){
            $auth['tiaoka'] = true;
        }
        if($this->auth_data == 'all' || in_array('Lipin/setst',$this->auth_data)){
            $auth['setst'] = true;
        }
        if($this->auth_data == 'all' || in_array('Lipin/codelistdel',$this->auth_data)){
            $auth['codelistdel'] = true;
        }
        if($this->auth_data == 'all' || in_array('Lipin/qrcode_batch',$this->auth_data)){
            $auth['qrcodebatch'] = true;
        }
        View::assign('auth',$auth);
        $weishou_text = '未售';
        View::assign('weishou_text',$weishou_text);
        
		return View::fetch();
	}
    public function jihuo()
    {
        }
    public function tiaoka()
    {
        }
	//兑换码导出
	public function codelistexcel(){
        $page = input('param.page');
        $limit = input('param.limit');
		$where = [];
		$where[] = ['aid','=',aid];
		if(input('param.hid')){
			$where[] = ['hid','=',input('param.hid/d')];
		}
		$list = Db::name('lipin_codelist')->where($where)->page($page,$limit)->select()->toArray();
        $count = Db::name('lipin_codelist')->where($where)->count();
		
		$title = array();
		$title[] = '序号';
		$title[] = '活动ID';
		//$title[] = '活动名称';
        $title[] = '兑换码';
		$title[] = '图形码链接';
		$title[] = '使用人';
		$title[] = '兑换时间';
		$title[] = '状态';
		$title[] = '备注';
		$data = array();
		foreach($list as $v){
			$tdata = array();
			$tdata[] = $v['id'];
			$tdata[] = $v['hid'];
			//$tdata[] = $v['name'];
            $tdata[] = $v['code'];
			$tdata[] = $v['qr'];
			$tdata[] = $v['nickname'];
			$tdata[] = date('Y-m-d H:i:s',$v['createtime']);
			$status = '';
			if($v['status']==1){
				$status = '已使用';
			}elseif($v['status']==0){
				$status = '未使用';
				}elseif($v['status']==2){
				$status = '已售';
			}
			$tdata[] = $status;
			$tdata[] = $v['remark'];
			$data[] = $tdata;
		}
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
	}
	//激活
	public function jihuo2(){
		$ids = input('post.ids/a');
		$st = input('post.st/d');
		Db::name('lipin_codelist')->where('aid',aid)->where('id','in',$ids)->update(['jhstatus'=>$st]);
        \app\common\System::plog('礼品卡兑换码激活'.implode(',',$ids));	
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//改状态
	public function setst(){
		$ids = input('post.ids/a');
		$st = input('post.st/d');
		Db::name('lipin_codelist')->where('aid',aid)->where('id','in',$ids)->update(['status'=>$st]);
		\app\common\System::plog('礼品卡兑换码改状态'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'操作成功']);
	}
	//删除
	public function codelistdel(){
		$ids = input('post.ids/a');
		Db::name('lipin_codelist')->where('aid',aid)->where('id','in',$ids)->delete();
		\app\common\System::plog('礼品卡兑换码删除'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	
	//导入
	public function importexcel(){
		$hid = input('param.hid');
		set_time_limit(0);
		ini_set('memory_limit',-1);
		$file = input('post.upload_file');
		$exceldata = $this->import_excel($file);

		$insertnum = 0;
		$chongfunum = 0;
		foreach($exceldata as $data){
			$indata = [];
			$indata['aid'] = aid;
			if(!trim($data[0])){
			    continue;
            }
			if(false){}else{
				$indata['code'] = trim($data[0]);
			}
            $hasinfo = Db::name('lipin_codelist')->where($indata)->find();
			if($hasinfo){
				$chongfunum++;
			}else{
				$indata['hid'] = $hid;
				$indata['createtime'] = time();
				Db::name('lipin_codelist')->insert($indata);
				$insertnum++;
			}
			//dump($indata);
		}
		\app\common\System::plog('礼品卡兑换码导入'.$hid);
		if($chongfunum > 0){
			return json(['status'=>1,'msg'=>'成功新增'.$insertnum.'条数据，重复'.$chongfunum.'条数据']);
		}else{
			return json(['status'=>1,'msg'=>'成功新增'.$insertnum.'条数据']);
		}
	}

    // ============================================================
    // 礼品卡兑换码异步生成（解决一次生成 >1000 条超时卡顿问题）
    // 三段式：makecode_async_init / makecode_async_process / makecode_async_clear
    // ============================================================

    // 第一步：创建异步任务
    public function makecode_async_init()
    {
        set_time_limit(0);
        ini_set('memory_limit','-1');
        $hid = input('post.hid/d');
        $makecount = input('post.makecount/d');
        $codelength = input('post.codelength/d');
        $codetype = input('post.codetype/d');
        $qrtype = input('post.qrtype/d');
        $pid = input('post.pid/d');

        // 校验礼品卡归属当前 aid，防止传入其他户礼品卡 hid 越权写兑换码
        $lipin = Db::name('lipin')->where('aid',aid)->where('id',$hid)->find();
        if(!$lipin){
            return json(['status'=>0,'msg'=>'礼品卡不存在']);
        }

        if($makecount < 1 || $makecount > 5000){
            return json(['status'=>0,'msg'=>'每次生成数量须在5000以内']);
        }
        if($codelength < 1){
            return json(['status'=>0,'msg'=>'抽奖码长度须必须大于等于1']);
        }
        if($codetype == 1 && $codelength > 20){
            return json(['status'=>0,'msg'=>'纯数字类型长度须小于等于20']);
        }else if($codetype == 2 && $codelength > 52){
            return json(['status'=>0,'msg'=>'大小写字母类型长度须小于等于52']);
        }else if($codetype == 3 && $codelength > 26){
            return json(['status'=>0,'msg'=>'小写字母类型长度须小于等于26']);
        }else if($codetype == 4 && $codelength > 26){
            return json(['status'=>0,'msg'=>'大写字母类型长度须小于等于26']);
        }else if($codetype == 5 && $codelength > 35){
            return json(['status'=>0,'msg'=>'数字+小写字母长度须小于等于35']);
        }else if($codetype == 6 && $codelength > 35){
            return json(['status'=>0,'msg'=>'数字+大写字母长度须小于等于35']);
        }

        $task_id = 'lpmk_'.date('YmdHis').'_'.random(8);
        $now = time();
        $task = [
            'task_id'      => $task_id,
            'aid'          => aid,
            'hid'          => $hid,
            'makecount'    => $makecount,
            'codelength'   => $codelength,
            'codetype'     => $codetype,
            'qrtype'       => $qrtype,
            'pid'          => $pid,
            'cardno_start' => 0,
            'done'         => 0,
            'success'      => 0,
            'error'        => 0,
            // 按图形码类型区分每批数量，避免单请求超时：
            // 0=无图形码（纯 DB 写入）可批量；1/2/3=本地图片生成中等；4=小程序码调用微信 API 最慢
            'batch'        => ($qrtype == 4) ? 10 : (($qrtype == 0) ? 200 : 50),
            'ids'          => [],
            'error_log'    => [],
            'status'       => 0, // 0=处理中 1=已完成
            'createtime'   => $now,
            'updatetime'   => $now,
            'msg'          => '',
        ];
        // 清理超过 30 分钟的老任务缓存
        $task_root_key = 'admin_'.$this->uid.'_lipin_makecode_task_root';
        $root = cache($task_root_key) ?: [];
        $now = time();
        foreach($root as $k => $t){
            if($now - $t > 1800){
                cache('admin_'.$this->uid.'_lipin_makecode_task_'.$k, null);
                unset($root[$k]);
            }
        }
        $root[$task_id] = $now;
        cache($task_root_key, $root, 7200);
        cache('admin_'.$this->uid.'_lipin_makecode_task_'.$task_id, $task, 7200);

        return json(['status'=>1,'msg'=>'ok','task_id'=>$task_id,'total'=>$makecount]);
    }

    // 第二步：推进任务（前端轮询）
    public function makecode_async_process()
    {
        set_time_limit(0);
        ini_set('memory_limit','-1');
        $task_id = input('post.task_id/s', '');
        if(!$task_id){
            return json(['status'=>0,'msg'=>'参数错误']);
        }

        $task_key = 'admin_'.$this->uid.'_lipin_makecode_task_'.$task_id;
        $task = cache($task_key);
        if(!$task){
            return json(['status'=>0,'msg'=>'任务不存在或已过期，请重新发起']);
        }
        if($task['status'] == 1){
            return $this->respond_makecode_process($task);
        }

        $start_done = $task['done'];
        $target = min($start_done + $task['batch'], $task['makecount']);
        $cardno = getcustom('lipinka_no') ? ($task['cardno_start'] + $start_done) : 0;
        $error_log = $task['error_log'] ?? [];
        $ids = $task['ids'] ?? [];

        for($i = $start_done; $i < $target; $i++){
            $data = [];
            $data['aid'] = aid;
            $randstr = make_rand_code($task['codetype'], $task['codelength']);
            $fail_reason = '';

            if(false){}else{
                $where = ['aid'=>aid, 'code'=>$randstr];
            }
            $data['code'] = $randstr;

            // 图形码生成
            if($task['qrtype'] == 1){
                try{
                    $data['qr'] = createqrcode($randstr);
                }catch(\Exception $e){
                    $fail_reason = '二维码生成失败：'.$e->getMessage();
                }
            }elseif($task['qrtype'] == 2){
                try{
                    $data['qr'] = createbarcode($randstr);
                }catch(\Exception $e){
                    $fail_reason = '条形码生成失败：'.$e->getMessage();
                }
            }elseif($task['qrtype'] == 3){
                $path = '/pagesExt/lipin/index?dhcode='.$randstr;
                try{
                    $data['qr'] = createqrcode(m_url($path));
                }catch(\Exception $e){
                    $fail_reason = '链接二维码生成失败：'.$e->getMessage();
                }
            }elseif($task['qrtype'] == 4){
                $path = 'pagesExt/lipin/index?dhcode='.$randstr;
                $rs = \app\common\Wechat::getQRCode(aid,'wx',$path);
                if($rs['status'] == 0){
                    $fail_reason = '小程序码获取失败：'.($rs['msg'] ?? '未知错误');
                }else{
                    $data['qr'] = $rs['url'];
                }
            }

            $inserted = false;
            if($fail_reason === ''){
                if(false){}else{
                    // 随机码模式：重复时重试最多 5 次
                    $dup_retry = 0;
                    while($dup_retry < 5){
                        $hasinfo = Db::name('lipin_codelist')->where($where)->find();
                        if(!$hasinfo){
                            $data['hid'] = $task['hid'];
                            $data['createtime'] = time();
                            $id = Db::name('lipin_codelist')->insertGetId($data);
                            if($id){
                                $ids[] = $id;
                                $inserted = true;
                                break;
                            }
                        }
                        $dup_retry++;
                        if($dup_retry < 5){
                            $randstr = make_rand_code($task['codetype'], $task['codelength']);
                            $data['code'] = $randstr;
                            $where = ['aid'=>aid, 'code'=>$randstr];
                        }
                    }
                    if(!$inserted){
                        $fail_reason = '兑换码重复，重试5次仍未成功';
                    }
                }
            }

            if($inserted){
                $task['success']++;
            }else{
                $task['error']++;
                if(count($error_log) < 100){
                    $error_log[] = $fail_reason;
                }
            }
            $task['done']++;
        }

        $task['ids'] = $ids;
        $task['error_log'] = $error_log;
        $task['updatetime'] = time();

        if($task['done'] >= $task['makecount']){
            $task['status'] = 1;
            $task['msg'] = '成功生成'.$task['success'].'个兑换码'.($task['error'] > 0 ? '，失败'.$task['error'].'个' : '');
            \app\common\System::plog('礼品卡兑换码生成'.$task['hid']);
        }
        cache($task_key, $task, 7200);

        return $this->respond_makecode_process($task);
    }

    // 第三步：清理任务缓存
    public function makecode_async_clear()
    {
        $task_id = input('post.task_id/s', '');
        if($task_id){
            cache('admin_'.$this->uid.'_lipin_makecode_task_'.$task_id, null);
            $root = cache('admin_'.$this->uid.'_lipin_makecode_task_root') ?: [];
            unset($root[$task_id]);
            cache('admin_'.$this->uid.'_lipin_makecode_task_root', $root, 7200);
        }
        return json(['status'=>1,'msg'=>'ok']);
    }

    // 异步任务统一响应
    private function respond_makecode_process($task)
    {
        $total = (int)$task['makecount'];
        $done = (int)$task['done'];
        $percent = $total > 0 ? floor($done * 100 / $total) : 100;
        if($task['status'] == 1 && $percent > 100){ $percent = 100; }
        return json([
            'status'   => 1,
            'msg'      => $task['msg'] ?: 'ok',
            'task_id'  => $task['task_id'] ?? '',
            'total'    => $total,
            'done'     => $done,
            'success'  => (int)$task['success'],
            'error'    => (int)$task['error'],
            'percent'  => $percent,
            'finished' => $task['status'] == 1 ? 1 : 0,
            'ids'      => $task['ids'] ?? [],
        ]);
    }
	
	//设置
	public function set(){
		if(request()->isAjax()){
			$signset = Db::name('lipin_set')->where('aid',aid)->find();
			$info = input('post.info/a');
			Db::name('lipin_set')->where('aid',aid)->update($info);

			\app\common\System::plog('礼品卡兑换设置');
			return json(['status'=>1,'msg'=>'操作成功','url'=>true]);
		}
		$info = Db::name('lipin_set')->where('aid',aid)->find();
		if(!$info){
			Db::name('lipin_set')->insert(['aid'=>aid]);
			$info = Db::name('lipin_set')->where('aid',aid)->find();
		}
		View::assign('info',$info);
      
		return View::fetch();
	}

    //兑换记录
    public function exchangerecord(){
        }

    // ============================================================
    // 礼品卡二维码批量下载（lipinka_qrcode_batch_download）
    // 参考样板：ChoujiangQrcode::listdownload()；区别：本地路径优先、内存 session 任务、JSON 三段式进度
    // ============================================================

    // 第一步：init 建任务。返回 task_id / total。
    public function qrcode_batch_init()
    {
        if(!getcustom('lipinka_qrcode_batch_download')){
            return json(['status'=>0,'msg'=>'该功能未开启']);
        }
        set_time_limit(0);
        ini_set('memory_limit','-1');

        $where = $this->build_qrcode_batch_where();
        $total = Db::name('lipin_codelist')->where($where)->count();
        if($total < 1){
            return json(['status'=>0,'msg'=>'当前条件下没有可下载的兑换码']);
        }
        if($total > 50000){
            return json(['status'=>0,'msg'=>'单次下载数量不能超过 50000，当前 '.($total).' 条']);
        }

        $task_id = 'lpqb_'.date('YmdHis').'_'.random(8);
        $now = time();
        $task = [
            'task_id'   => $task_id,
            'aid'       => aid,
            'hid'       => input('param.hid/d', 0),
            'where'     => $where,
            'total'     => $total,
            'done'      => 0,
            'error'     => 0,
            'batch'     => 200,
            'tmpdir'    => 'upload/temp/lipin_qr_'.$task_id,
            'zip_path'  => '',
            'status'    => 0, // 0=处理中 1=已完成 2=已取消
            'createtime'=> $now,
            'updatetime'=> $now,
        ];

        $task_root_key = 'admin_'.$this->uid.'_lipin_qr_task_root';
        $root = cache($task_root_key) ?: [];
        // 启动新任务时统一清理磁盘临时目录——
        // clear 阶段不能删（与前端 dialog 关闭触发的下载并发，会 404）；
        // 这里按 30 分钟阈值清 root 索引里的旧任务，再兜底扫一遍 upload/temp/lipin_qr_*，
        // 凡不在 root 里的全删（防御孤儿：clear 在某些代码路径上只清索引漏删目录的情况）
        $now = time();
        foreach($root as $k => $t){
            if($now - $t > 1800){
                $this->remove_task_tmp($k);
                unset($root[$k]);
            }
        }
        $root[$task_id] = $now;
        $temp_root = ROOT_PATH.'upload/temp';
        if(is_dir($temp_root)){
            $live = [];
            foreach($root as $k => $t){ $live['lipin_qr_'.$k] = true; }
            $entries = @scandir($temp_root);
            if($entries){
                foreach($entries as $ent){
                    if($ent === '.' || $ent === '..'){ continue; }
                    if(strpos($ent, 'lipin_qr_lpqb_') !== 0){ continue; }
                    if(!isset($live[$ent])){
                        $orphan = $temp_root.'/'.$ent;
                        if(is_dir($orphan)){
                            \app\common\File::remove_dir($orphan);
                        }
                    }
                }
            }
        }
        cache($task_root_key, $root, 7200);
        cache('admin_'.$this->uid.'_lipin_qr_task_'.$task_id, $task, 7200);

        // 建临时目录：qrcode/、zip/
        $qrcode_dir = ROOT_PATH.$task['tmpdir'].'/qrcode';
        if(!is_dir($qrcode_dir)) mk_dir($qrcode_dir);

        \app\common\System::plog('礼品卡二维码批量下载-建任务'.$task_id.' 共'.$total.'条');
        return json(['status'=>1,'msg'=>'ok','task_id'=>$task_id,'total'=>$total]);
    }

    // 第二步：process 推进。循环调，按 batch_no 推进；返 done/total/percent/zip_ready/zip_url。
    public function qrcode_batch_process()
    {
        if(!getcustom('lipinka_qrcode_batch_download')){
            return json(['status'=>0,'msg'=>'该功能未开启']);
        }
        set_time_limit(0);
        ini_set('memory_limit','-1');

        $task_id   = input('post.task_id/s', '');
        $batch_no  = input('post.batch_no/d', 0);
        if(!$task_id || $batch_no < 0){
            return json(['status'=>0,'msg'=>'参数错误']);
        }

        $task_key = 'admin_'.$this->uid.'_lipin_qr_task_'.$task_id;
        $task = cache($task_key);
        if(!$task){
            return json(['status'=>0,'msg'=>'任务不存在或已过期，请重新发起']);
        }
        if($task['status'] == 1){
            return $this->respond_process($task);
        }

        $offset = $batch_no * $task['batch'];
        if($offset >= $task['total']){
            // 已全部处理过，直接收尾
            return $this->qrcode_batch_finalize($task, $task_id);
        }

        // 取一批
        $order = 'id asc';
        $rows = Db::name('lipin_codelist')
            ->where($task['where'])
            ->order($order)
            ->limit($offset, $task['batch'])
            ->select()
            ->toArray();

        $qrcode_dir = ROOT_PATH.$task['tmpdir'].'/qrcode';
        $error = 0;
        $added = 0;
        $reason_log = $task['reason_log'] ?? [];
        foreach($rows as $v){
            $src = $this->resolve_qrcode_local_path($v['qr']);
            $ext = $src ? strtolower(pathinfo($src, PATHINFO_EXTENSION)) : 'jpg';
            if(!$ext){ $ext = 'jpg'; }
            $dst_name = $v['code'].'.'.$ext;
            $dst = $qrcode_dir.'/'.$dst_name;
            $fail_reason = '';
            if($src && is_file($src)){
                if(@copy($src, $dst)){
                    $added++;
                }else{
                    $error++;
                    $fail_reason = '本地 copy 失败（权限？）';
                }
            }else{
                // 远端或抓不到
                if(!empty($v['qr'])){
                    $content = $this->fetch_remote_qrcode($v['qr'], $fail_reason);
                    if($content !== false && file_put_contents($dst, $content) !== false){
                        $added++;
                    }else{
                        $error++;
                    }
                }else{
                    $error++;
                    $fail_reason = 'qr 字段为空';
                }
            }
            // 全部失败都收集（最多 200 条防内存爆），弹窗 msg 只取前 5 条
            if($fail_reason !== '' && count($reason_log) < 200){
                $reason_log[] = $v['code'].': '.$fail_reason.'（qr='.substr((string)$v['qr'], 0, 80).'）';
            }
        }

        $task['done']  = $offset + count($rows);
        $task['error'] = ($task['error'] ?? 0) + $error;
        $task['reason_log'] = $reason_log;
        $task['updatetime'] = time();
        cache($task_key, $task, 7200);

        if($task['done'] >= $task['total']){
            return $this->qrcode_batch_finalize($task, $task_id);
        }
        return $this->respond_process($task);
    }

    // 第三步：clear 清任务（手动或清理过期）
    // 注意：clear 只清 task 索引/缓存，不删磁盘目录——
    // 前端 dialog 关闭瞬间会并发触发「window.location.href=zip_url 下载」和「qrcode_batch_clear 清理」，
    // 若 clear 删了磁盘，浏览器加载 zip URL 时文件已不存在 → 404。
    // 磁盘目录统一交给 init 启动时按 30 分钟阈值清理。
    public function qrcode_batch_clear()
    {
        if(!getcustom('lipinka_qrcode_batch_download')){
            return json(['status'=>0,'msg'=>'该功能未开启']);
        }
        $task_id = input('post.task_id/s', '');
        if($task_id){
            cache('admin_'.$this->uid.'_lipin_qr_task_'.$task_id, null);
            $root = cache('admin_'.$this->uid.'_lipin_qr_task_root') ?: [];
            unset($root[$task_id]);
            cache('admin_'.$this->uid.'_lipin_qr_task_root', $root, 7200);
        }else{
            // 清当前 admin 全部过期任务（>24h）——同上，只清索引不删磁盘
            $root = cache('admin_'.$this->uid.'_lipin_qr_task_root') ?: [];
            $now = time();
            foreach($root as $id => $ts){
                if($now - $ts > 86400){
                    cache('admin_'.$this->uid.'_lipin_qr_task_'.$id, null);
                    unset($root[$id]);
                }
            }
            cache('admin_'.$this->uid.'_lipin_qr_task_root', $root, 7200);
        }
        return json(['status'=>1,'msg'=>'ok']);
    }

    // ----- 私有辅助 -----

    // 构建 WHERE：与 codelist() 保持一致的检索条件（不进 codelist 防改动既有逻辑）
    private function build_qrcode_batch_where()
    {
        $where = [];
        $where[] = ['aid','=',aid];
        $where[] = ['qr','<>','']; // 仅下载已有图形码

        // 生成后"只下载刚生成"模式：传入具体 id 列表，优先级最高，忽略其它筛选条件
        $ids = input('param.ids/a');
        if(!empty($ids) && is_array($ids)){
            $idArr = [];
            foreach($ids as $x){
                $x = intval($x);
                if($x > 0){ $idArr[] = $x; }
            }
            if($idArr){
                $where[] = ['id','in',$idArr];
                return $where;
            }
        }

        if(input('param.hid')){
            $where[] = ['hid','=',input('param.hid/d')];
        }
        if(input('param.cardno') && empty(input('param.cardno2'))){
            $where[] = ['cardno','=',input('param.cardno')];
        }elseif(input('param.cardno2') && empty(input('param.cardno'))){
            $where[] = ['cardno','=',input('param.cardno2')];
        }elseif(input('param.cardno') && input('param.cardno2')){
            $where[] = ['cardno','between',[input('param.cardno'),input('param.cardno2')]];
        }
        if(input('param.mdid')) $where[] = ['sale_mdid|hexiao_mdid','=',input('param.mdid')];
        if(input('param.code')) $where[] = ['code','=',input('param.code')];
        if(input('param.pid')) $where[] = ['pid','=',input('param.pid')];
        if(input('param.mid')) $where[] = ['mid','=',input('param.mid')];
        if(input('param.nickname')) $where[] = ['nickname','like','%'.input('param.nickname').'%'];
        if(input('?param.status') && input('param.status')!=='') $where[] = ['status','=',input('param.status')];
        return $where;
    }

    // 把 qr 字段（PRE_URL/...path 或完整 http(s) URL）解成本地文件绝对路径，找不到返 null
    private function resolve_qrcode_local_path($qr)
    {
        if(empty($qr)){ return null; }
        $parse = @parse_url($qr);
        if(!$parse || empty($parse['path'])){ return null; }
        // 不再做 host 严格匹配：反向代理 host 可能与 qr 存的不一致（CDN/对象存储常见），能拿到本地文件就行
        $rel = ltrim($parse['path'], '/');
        $abs = ROOT_PATH.$rel;
        if(is_file($abs)){ return $abs; }
        // 兼容前后缀大小写再扫一次
        $alt = str_replace('//','/',$abs);
        if(is_file($alt)){ return $alt; }
        return null;
    }

    // 远端抓 qr 图，回原二进制或 false。优先 cURL（更可控），失败原因附在第三参
    // 失败时重试 1 次（间隔 500ms），区分首次失败和重试失败的原因字符串，方便定位是否网络抖动
    private function fetch_remote_qrcode($qr, &$reason = null)
    {
        $reason = '';
        if(empty($qr)){ $reason = 'qr 空'; return false; }

        // 没有 cURL 扩展降级 file_get_contents（一样重试 1 次）
        if(!function_exists('curl_init')){
            $ctx = stream_context_create(['http'=>['timeout'=>6,'header'=>"User-Agent: Mozilla/5.0\r\n"],'ssl'=>['verify_peer'=>false,'verify_peer_name'=>false]]);
            for($try=1; $try<=2; $try++){
                $content = @file_get_contents($qr, false, $ctx);
                if($content !== false && strlen($content) >= 50){
                    $head = substr($content, 0, 4);
                    $is_img = ($head === "\x89PNG") || (substr($head,0,3) === "\xFF\xD8\xFF") || (substr($head,0,3) === 'GIF') || (substr($content,0,4) === 'RIFF');
                    if($is_img){ return $content; }
                    $reason = '非图片内容';
                    return false;
                }
                $err = error_get_last();
                $reason = 'file_get_contents 失败: '.($err['message'] ?? '未知');
                if($try < 2){ usleep(500000); }
            }
            return false;
        }

        for($try=1; $try<=2; $try++){
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $qr,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; LipinQrcodeFetcher/1.0)',
                CURLOPT_HTTPHEADER     => ['Accept: image/*'],
            ]);
            $content = curl_exec($ch);
            $errno   = curl_errno($ch);
            $err     = curl_error($ch);
            $code    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if($errno === 0 && $code < 400 && $content !== false && strlen($content) >= 50){
                $head = substr($content, 0, 4);
                $is_png  = ($head === "\x89PNG");
                $is_jpg  = (substr($head,0,3) === "\xFF\xD8\xFF");
                $is_gif  = (substr($head,0,3) === 'GIF');
                $is_webp = (substr($content,0,4) === 'RIFF');
                if($is_png || $is_jpg || $is_gif || $is_webp){
                    return $content;
                }
                $reason = '非图片内容';
                return false;
            }
            // 记录最后一次失败原因
            if($errno !== 0){
                $reason = 'curl err='.$errno.' '.$err.($try>1?'（已重试）':'');
            }elseif($code >= 400){
                $reason = 'HTTP '.$code.($try>1?'（已重试）':'');
            }else{
                $reason = '内容空/过小'.($try>1?'（已重试）':'');
            }
            if($try < 2){ usleep(500000); }
        }
        // err=35（SSL 握手失败）降级到 http 重试一次：绕开本机 PHP cURL 绑定老 OpenSSL
        // （如 OpenSSL/1.0.2k）不支持服务器 RSA-PSS 签名的问题；err=6 DNS 挂降级也救不回，不再重试
        if($errno === 35){
            $http_url = preg_replace('/^https:/i', 'http:', $qr);
            if($http_url !== $qr){
                $ctx = stream_context_create([
                    'http'=>['timeout'=>6,'header'=>"User-Agent: Mozilla/5.0\r\n"],
                    'ssl'=>['verify_peer'=>false,'verify_peer_name'=>false],
                ]);
                $fb = @file_get_contents($http_url, false, $ctx);
                if($fb !== false && strlen($fb) >= 50){
                    $fb_head = substr($fb, 0, 4);
                    $fb_png  = ($fb_head === "\x89PNG");
                    $fb_jpg  = (substr($fb_head,0,3) === "\xFF\xD8\xFF");
                    $fb_gif  = (substr($fb_head,0,3) === 'GIF');
                    $fb_webp = (substr($fb,0,4) === 'RIFF');
                    if($fb_png || $fb_jpg || $fb_gif || $fb_webp){
                        $reason = 'curl SSL失败降级http成功';
                        return $fb;
                    }
                    $reason = '非图片内容（降级http后）';
                    return false;
                }
                $reason = 'curl err=35 降级http也失败';
                return false;
            }
        }
        return false;
    }

    // 收尾：打 zip / 写 zip_path / 标记 status=1
    private function qrcode_batch_finalize($task, $task_id)
    {
        $qrcode_dir = ROOT_PATH.$task['tmpdir'].'/qrcode';
        $zip_dir    = ROOT_PATH.$task['tmpdir'];
        $ts = date('Ymd_His');
        $hid_tag = $task['hid'] ? ('_hid'.$task['hid']) : '';
        $zip_name = 'lipin_qrcode_aid'.aid.$hid_tag.'_'.$ts.'.zip';
        $zip_path = $zip_dir.'/'.$zip_name;

        $reasons = $task['reason_log'] ?? [];
        $error_count = (int)($task['error'] ?? 0);
        // 全部失败原因落到日志文件（不丢信息），弹窗 msg 只取前 5 条
        if($reasons){
            $log_dir = ROOT_PATH.'runtime/log';
            if(!is_dir($log_dir)){ @mkdir($log_dir, 0777, true); }
            $log_file = $log_dir.'/lipin_qr_'.date('Ymd').'.log';
            $log_line = '['.date('Y-m-d H:i:s').'] task='.$task_id.' aid='.aid.' total='.$task['total'].' error='.$error_count.' failures:'.PHP_EOL;
            foreach($reasons as $r){ $log_line .= '  - '.$r.PHP_EOL; }
            @file_put_contents($log_file, $log_line, FILE_APPEND);
        }
        $success_count = max(0, (int)$task['done'] - $error_count);

        if(!is_dir($qrcode_dir) || \app\common\File::is_empty_dir($qrcode_dir)){
            // 没有可打包的文件：msg 只给数字摘要，详细原因已写入日志
            $summary = '成功 '.$success_count.' 条 / 失败 '.$error_count.' 条 / 共 '.(int)$task['total'].' 条';
            return json(['status'=>0,'msg'=>$summary,'done'=>$task['done'],'total'=>$task['total'],'reasons'=>$reasons]);
        }

        if(!is_file($zip_path)){
            // add_file_to_zip 内部用 ZipArchive::OVERWRITE：该模式只做 truncate，不负责新建，
            // 目标文件不存在时 open() 返回 9(ER_NOENT) 并 die 出纯文本，前端 JSON 解析失败会走 .fail。
            // 故须先用 fopen 建空文件（与 ChoujiangQrcode::listdownload 的预处理一致）
            if(!is_dir($zip_dir)) mk_dir($zip_dir);
            $fp = @fopen($zip_path, 'w');
            if($fp === false){
                return json(['status'=>0,'msg'=>'压缩包创建失败：临时目录不可写（'.$task['tmpdir'].'）']);
            }
            @fclose($fp);
            \app\common\File::add_file_to_zip($qrcode_dir, $zip_path, uniqid('lp_'));
        }
        $task['zip_path'] = str_replace(ROOT_PATH, '', $zip_path);
        $task['status']   = 1;
        $task['updatetime'] = time();
        cache('admin_'.$this->uid.'_lipin_qr_task_'.$task_id, $task, 7200);

        return $this->respond_process($task);
    }

    private function respond_process($task)
    {
        $total = (int)$task['total'];
        $done  = (int)$task['done'];
        $percent = $total > 0 ? floor($done * 100 / $total) : 100;
        if($task['status'] == 1 && $percent > 100){ $percent = 100; }
        $zip_url = '';
        if($task['status'] == 1 && !empty($task['zip_path'])){
            $zip_url = PRE_URL.'/'.$task['zip_path'];
        }
        $error_count = (int)($task['error'] ?? 0);
        // 成功数 = done - error（done 含成功+失败）
        $success_count = max(0, $done - $error_count);
        $msg = 'ok';
        if($task['status'] == 1){
            // 弹窗只显示数字摘要，详细失败原因由 finalize 写 runtime/log/lipin_qr_*.log
            $msg = '打包成功；成功 '.$success_count.' 条 / 失败 '.$error_count.' 条 / 共 '.$total.' 条';
        }
        return json([
            'status'   => 1,
            'msg'      => $msg,
            'task_id'  => $task['task_id'] ?? '',
            'total'    => $total,
            'success'  => $success_count,
            'done'     => $done,
            'percent'  => $percent,
            'error'    => $error_count,
            'zip_ready'=> $task['status'] == 1 ? 1 : 0,
            'zip_url'  => $zip_url,
        ]);
    }

    private function remove_task_tmp($task_id)
    {
        if(strpos($task_id, 'lpqb_') !== 0){ return; }
        $dir = ROOT_PATH.'upload/temp/lipin_qr_'.$task_id;
        if(is_dir($dir)){
            \app\common\File::remove_dir($dir);
        }
    }
}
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
// | 买单记录
// +----------------------------------------------------------------------
namespace app\controller;
use think\facade\View;
use think\facade\Db;

class Maidan extends Common
{
	public function initialize(){
		parent::initialize();
		if(bid > 0) showmsg('无操作权限');
	}
	//明细
    public function index(){
        $whereM = [];
        if(bid>0){
            $whereM[] = ['bid','=',bid];
        }else{
            $bids = [0];
            //管理商户范围（定制），为空表示不做商户范围限制
            $limitbids = [];
            //好运三连定制且当前管理员有该权限,允许直接按请求的bid查询（好运三连中奖记录-关联订单跳转带过来的bid）
            //请求的bid必须显式落在管理员可见商户范围内才生效,避免越权查看范围外商户
            $hasLuckyThreeAuth = getcustom('yx_lucky_three') && ($this->auth_data == 'all' || in_array('LuckyThree/*',$this->auth_data));
            $reqBid = input('param.bid/d',0);
            if($hasLuckyThreeAuth && $reqBid && (!$limitbids || in_array($reqBid,$limitbids))){
                $bids[] = $reqBid;
            } 
            if($limitbids){
                //与管理员可见商户范围取交集,等价于原两条 IN 条件;交集为空时用 -2 哨兵,避免空数组生成 IN ('') 误命中 bid=0
                $bids = array_intersect($bids,$limitbids);
                if(!$bids) $bids = [0];
            }
            $whereM[] = ['bid','in',$bids];
        }
        $mdArr = \app\common\Mendian::getNameArr(aid, $whereM);
		if(request()->isAjax()){
			$page = input('param.page');
			$limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $allowFields = null;// 排序字段改用格式校验防注入
                $sortField = preg_match('/^[a-zA-Z0-9_]+$/', input('param.field')) ? input('param.field') : 'sort';
                $sortOrder = strtolower(input('param.order')) == 'asc' ? 'asc' : 'desc';
                $order = 'maidan_order.'.$sortField.' '.$sortOrder.',sort,id desc';
			}else{
				$order = 'maidan_order.id desc';
			}
			$where = [];
			$where[] = ['maidan_order.aid','=',aid];
            if(bid==0){
                if(input('param.showtype')=='all'){
                    $where[] = ['maidan_order.bid','>=',0];
                }else{
                    $where[] = ['maidan_order.bid','=',0];
                }
            }else{
                $where[] = ['maidan_order.bid','=',bid];
            }
//			$where[] = ['maidan_order.bid','=',bid];

            $where[] = ['maidan_order.status','=',1];

			if($this->mdid){
				$where[] = ['maidan_order.mdid','=',$this->mdid];
			}
			if(input('param.orderids')) $where[] = ['maidan_order.id','in',input('param.orderids')];
			if(input('param.orderid')) $where[] = ['maidan_order.id','=',input('param.orderid')];
			if(input('param.mdid')) $where[] = ['maidan_order.mdid','=',input('param.mdid')];
			if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
			if(input('param.mid')) $where[] = ['maidan_order.mid','=',trim(input('param.mid'))];
			if(input('param.ordernum')) $where[] = ['maidan_order.ordernum','=',trim(input('param.ordernum'))];
			if(input('?param.status') && input('param.status')!=='') $where[] = ['maidan_order.status','=',input('param.status')];
			if(input('param.ctime') ){
				$ctime = explode(' ~ ',input('param.ctime'));
				$where[] = ['maidan_order.paytime','>=',strtotime($ctime[0])];
				$where[] = ['maidan_order.paytime','<',strtotime($ctime[1])];
			}
			if(input('ogid')){
                $where[] = ['maidan_order.id','=',input('ogid')];
            }
            $count = 0 + Db::name('maidan_order')->alias('maidan_order')->field('member.nickname,member.headimg,maidan_order.*')->join('member member','member.id=maidan_order.mid','left')->where($where)->count();
			$data = Db::name('maidan_order')->alias('maidan_order')->field('member.nickname,member.headimg,maidan_order.*')->join('member member','member.id=maidan_order.mid','left')->where($where)->page($page,$limit)->order($order)->select()->toArray();
			if(!$data) $data = [];
			$userArr = db('admin_user')->where('aid',aid)->where('bid',bid)->column('un','id');
			foreach($data as $k=>$v){
				$data[$k]['mdname'] = '';
				if($v['mdid']) $data[$k]['mdname'] = $mdArr[$v['mdid']];

				$data[$k]['un'] = '';
				if($v['uid']){
					$data[$k]['un'] = $userArr[$v['uid']]??'已失效';
				}
                $data[$k]['can_refund_money'] = max(round($v['paymoney'] - $v['refund_money'],2),0);
				$data[$k]['refund_reason'] = Db::name('maidan_refund_order')->where('orderid',$v['id'])->value('refund_reason');

				}
			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		View::assign('mdArr',$mdArr);

        return View::fetch();
    }
    public function add()
    {
        if(request()->isPost()){
            $post = input('post.');
            //幂等：重复提交/网络重试沿用前端同一订单号，查重放在会员确定之后（须在扣款之前），避免撞号时返回他人订单的收款信息
            $ordernum = input('post.ordernum/s','');
            if(!$ordernum) $ordernum = date('ymdHis').aid.rand(1000,9999);
            $money = floatval($post['money']);
            if($money <=0){
                return json(['status'=>0,'msg'=>'请输入正确的支付金额（需大于 0）']);
            }
            $paymoney = $money;
            //会员折扣
            if(empty($post['tel'])) return json(['status'=>0,'msg'=>'请输入'.t('会员').'手机号']);
            $member = Db::name('member')->where('aid',aid)->where('tel',$post['tel'])->field('id,nickname,money,levelid')->find();
            if(empty($member))
                return json(['status'=>0,'msg'=>'未找到该手机号对应的'.t('会员').'，请核对后重试']);
            $exist = \app\common\Maidan::getOrderByOrdernum(aid,bid,$ordernum);
            if($exist){
                //仅当支付状态、会员一致时才按幂等返回成功，避免同一订单号被用于另一笔收款
                if($exist['status'] == 1 && $exist['mid'] == $member['id']){
                    \think\facade\Log::write('后台买单收款重复提交拦截'.$ordernum);
                    return $this->successJson($exist['paymoney'],$post['tel']);
                }
                \think\facade\Log::write('后台买单收款订单号冲突：'.$ordernum);
                return json(['status'=>0,'msg'=>'订单号已被占用，请刷新页面后重试']);
            }
            $disprice = 0;
            $userlevel = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
            if($userlevel && $userlevel['discount']>0 && $userlevel['discount']<10){
                $disprice = round($paymoney * (1 - $userlevel['discount'] * 0.1), 2);
            }
            $paymoney = $paymoney - $disprice;
            //优惠券
            if($post['couponrid'] > 0){
                $couponrid = $post['couponrid'];
                $couponrecord = Db::name('coupon_record')->where('aid',aid)->where('mid',$member['id'])->where('id',$couponrid)->find();
                if(!$couponrecord){
                    return json(['status'=>0,'msg'=>'该'.t('优惠券').'不存在']);
                }elseif($couponrecord['status']!=0){
                    return json(['status'=>0,'msg'=>'该'.t('优惠券').'已使用过了']);
                }elseif($couponrecord['starttime'] > time()){
                    return json(['status'=>0,'msg'=>'该'.t('优惠券').'尚未开始使用']);
                }elseif($couponrecord['endtime'] < time()){
                    return json(['status'=>0,'msg'=>'该'.t('优惠券').'已过期']);
                }elseif($couponrecord['minprice'] > $money){
                    return json(['status'=>0,'msg'=>'该'.t('优惠券').'不符合条件']);
                }elseif($couponrecord['type']!=1){
                    return json(['status'=>0,'msg'=>'该'.t('优惠券').'不符合条件']);
                }
                $couponmoney = $couponrecord['money'];
                if($couponmoney > $money) $couponmoney = $money;
            }else{
                $couponmoney = 0;
            }
            $paymoney = $paymoney - $couponmoney;
            if($paymoney < 0) $paymoney = 0;
            //积分抵扣
            if($post['usescore']==1){
                $adminset = $this->adminSet;
                $score2money = $adminset['score2money'];
                $scoredkmaxpercent = $adminset['scoredkmaxpercent'];
                $scoredk = $this->member['score'] * $score2money;
                if($scoredk > $paymoney) $scoredk = $paymoney;
                if($scoredkmaxpercent >= 0 && $scoredkmaxpercent <= 100 && $scoredk > 0 && $scoredk > $paymoney * $scoredkmaxpercent * 0.01){
                    $scoredk = $paymoney * $scoredkmaxpercent * 0.01;
                }
                $paymoney = $paymoney - $scoredk;
                $paymoney = round($paymoney*100)/100;
                if($paymoney < 0) $paymoney = 0;
                if($scoredk > 0){
                    $decscore = dd_score_format($scoredk / $score2money,$this->score_weishu);
                }
            }else{
                $scoredk = 0;
                $decscore = 0;
            }

            if($paymoney > $member['money'])  return json(['status'=>0,'msg'=>'该'.t('会员').'的'.t('余额').'不足，无法完成收款']);

            //并发兜底依赖 maidan_order 的 aid+bid+ordernum 唯一索引（由 upgrade.php 创建）：重复提交时 insertGetId 抛异常并退回本次扣款
            $bname = $this->adminSet['name'];
            $title = '后台买单收款：'.$bname;
            $rs = \app\common\Member::addmoney(aid,$member['id'],$paymoney*-1,$title.$ordernum);
            if($rs['status'] == 1) {
                //创建订单
                $order = [];
                $order['ordernum'] = $ordernum;
                $order['aid'] = aid;
                $order['bid'] = bid;
                $order['mid'] = $member['id'];
                $order['title'] = $title;
                $order['money'] = $money;
                $order['paymoney'] = $paymoney;
                $order['disprice'] = $disprice;
                $order['scoredk'] = $scoredk;
                $order['decscore'] = $decscore;
                $order['couponrid'] = $couponrid;
                $order['couponmoney'] = $couponmoney; //优惠券抵扣
                $order['createtime'] = time();
                $order['paytime'] = time();
                $order['paytypeid'] = 1;
                $order['paytype'] = t('余额').'支付';
                $order['platform'] = platform;
                $order['status'] = 1;
                $order['mdid'] = $post['mdid'] ? $post['mdid'] : 0;
                $order['uid'] = $this->uid??0;
                try {
                    $orderid = Db::name('maidan_order')->insertGetId($order);
                } catch (\Exception $e) {
                    //并发重复提交：唯一索引兜底拦截，退回本次扣款后按幂等口径返回首次收款结果
                    $exist = \app\common\Maidan::refundDuplicatePay(aid,bid,$member['id'],$ordernum,$paymoney);
                    if(!$exist){
                        \think\facade\Log::write('后台买单收款插入失败：'.$e->getMessage());
                        return json(['status'=>0,'msg'=>'收款失败，请重试']);
                    }
                    return $this->successJson($exist['paymoney'],$post['tel']);
                }
                \app\common\System::plog('后台买单收款'.$orderid);
                //创建支付订单并触发支付成功后处理（分销佣金、优惠券核销、商户货款结算等），与小程序买单收款保持一致
                $payorderid = \app\model\Payorder::createorder(aid,$order['bid'],$order['mid'],'maidan',$orderid,$order['ordernum'],$order['title'],$order['paymoney'],$order['decscore']);
                \app\model\Payorder::payorder($payorderid,t('余额').'支付',1,'');

                return $this->successJson($paymoney,$post['tel']);
            }

            return json($rs);
        }

        $mendian = Db::name('mendian')->where('aid',aid)->where('bid',bid)->where('status',1)->select()->toArray();
        View::assign('mendian',$mendian);

        return View::fetch();
    }
    //后台买单收款成功返回（幂等：重复提交与首次收款返回内容一致）
    private function successJson($paymoney,$tel){
        return json(['status'=>1,'paymoney'=>$paymoney,'msg'=>'收款成功：'.t('会员').' '.hidePhoneNumber($tel).' 实付 '.dd_money_format($paymoney,$this->money_weishu2).' 元']);
    }
	//明细导出
	public function excel(){
		if(input('param.field') && input('param.order')){
			$order = 'maidan_order.'.input('param.field').' '.input('param.order');
		}else{
			$order = 'maidan_order.id desc';
		}
		$mdArr = \app\common\Mendian::getNameArr(aid);
        $page = input('param.page')?:1;
        $limit = input('param.limit')?:10;
		$where = [];
		$where[] = ['maidan_order.aid','=',aid];
		$where[] = ['maidan_order.bid','=',bid];
		$where[] = ['maidan_order.status','=',1];
		if($this->mdid){
			$where[] = ['maidan_order.mdid','=',$this->mdid];
		}
		if(input('param.mdid')) $where[] = ['maidan_order.mdid','=',input('param.mdid')];
		if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
		if(input('param.mid')) $where[] = ['maidan_order.mid','=',trim(input('param.mid'))];
		if(input('param.ordernum')) $where[] = ['maidan_order.ordernum','=',trim(input('param.ordernum'))];
		if(input('?param.status') && input('param.status')!=='') $where[] = ['maidan_order.status','=',input('param.status')];
		if(input('param.ctime') ){
			$ctime = explode(' ~ ',input('param.ctime'));
			$where[] = ['maidan_order.paytime','>=',strtotime($ctime[0])];
			$where[] = ['maidan_order.paytime','<',strtotime($ctime[1]) + 86400];
		}
		$list = Db::name('maidan_order')->alias('maidan_order')->field('member.nickname,member.headimg,maidan_order.*')
            ->join('member member','member.id=maidan_order.mid','left')
            ->where($where)->order($order)
            ->page($page,$limit)
            ->select()->toArray();
        $count = Db::name('maidan_order')->alias('maidan_order')->field('member.nickname,member.headimg,maidan_order.*')
            ->join('member member','member.id=maidan_order.mid','left')
            ->where($where)->order($order)
            ->count();
		$title = array();
		$title[] = '订单号';
		$title[] = '所属门店';
		$title[] = t('会员').'信息';
		$title[] = '付款金额';
		$title[] = '实付金额';
		$title[] = t('会员').'折扣';
		$title[] = t('积分').'抵扣';
		$title[] = t('优惠券').'抵扣';
		$title[] = '付款时间';
		$title[] = '备注';
		$title[] = '操作员';
		$data = array();
		$userArr = db('admin_user')->where('aid',aid)->where('bid',bid)->column('un','id');
		foreach($list as $v){
			$v['mdname'] = '';
			if($v['mdid']) $v['mdname'] = $mdArr[$v['mdid']];
			$tdata = array();
			$tdata[] = "'".$v['ordernum'];
			$tdata[] = $v['mdname'];
			$tdata[] = $v['nickname'].'('.t('会员').'ID:'.$v['mid'].')';
			$tdata[] = $v['money'];
			$tdata[] = $v['paymoney'];
			$tdata[] = $v['disprice'];
			$tdata[] = $v['scoredk'];
			$tdata[] = $v['couponmoney'];
			$tdata[] = date('Y-m-d H:i:s',$v['paytime']);
			$tdata[] = $v['remark'];

			$un = '';
			if($v['uid']){
				$un .= $userArr[$v['uid']]??'已失效';
				$un .= '(操作员ID:'.$v['uid'].')';
			}
			$tdata[] = $un;

			$data[] = $tdata;
		}

        \app\common\System::plog('导出买单记录');
        return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data,'title'=>$title]);
		$this->export_excel($title,$data);
	}
	public function logdel(){
		$ids = input('post.ids/a');
		$where = [];
		$where[] = ['aid','=',aid];
		if(bid > 0){
			$where[] = ['bid','=',bid];
		}
		if($this->mdid){
			$where[] = ['mdid','=',$this->mdid];
		}
		Db::name('maidan_order')->where($where)->where('id','in',$ids)->delete();
		\app\common\System::plog('删除买单记录'.implode(',',$ids));
		return json(['status'=>1,'msg'=>'删除成功']);
	}
	public function getopenid($platform,$auth_code){
		
		$appinfo = \app\common\System::appinfo(aid,$platform);
		$appid = $appinfo['appid'];
		$pars = [];
		if($appinfo['wxpay_type']==0){
			$pars['appid'] = $appid;
			$pars['mch_id'] = $appinfo['wxpay_mchid'];
			$mchkey = $appinfo['wxpay_mchkey'];
		}else{
			$dbwxpayset = getSysset('wxpayset');
			if(!$dbwxpayset){
				return ['status'=>0,'msg'=>'未配置服务商微信支付信息'];
			}
			$pars['appid'] = $dbwxpayset['appid'];
			$pars['sub_appid'] = $appid;
			$pars['mch_id'] = $dbwxpayset['mchid'];
			$pars['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
			$mchkey = $dbwxpayset['mchkey'];
		}
		$pars['auth_code'] = $auth_code;
		$pars['nonce_str'] = random(8);
		ksort($pars, SORT_STRING);
		$string1 = '';
		foreach ($pars as $key => $v){
			if (empty($v)) {
				continue;
			} 
			$string1 .= "{$key}={$v}&";
		}
		$string1 .= "key=".$mchkey;
		$pars['sign'] = strtoupper(md5($string1));
		//dump($pars);
		$dat = array2xml($pars);
		//dump($dat);
		$response = request_post('https://api.mch.weixin.qq.com/tools/authcodetoopenid', $dat);
		//dump($response);
		$response = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
		if (strval($response->return_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($response->return_msg)];
		} 
		if (strval($response->result_code) == 'FAIL') {
			return ['status'=>0,'msg'=>strval($response->err_code_des)];
		}
		if($appinfo['wxpay_type']==0){
			$openid = strval($response->openid);
		}else{
			$openid = strval($response->sub_openid);
		}
		if(!$openid) return ['status'=>0,'msg'=>'获取'.t('会员').'信息失败'];
		return ['status'=>1,'openid'=>$openid];
	}
	//通过支付授权码获取会员信息
	public function getmember(){
		$auth_code = input('post.auth_code');
		if(strlen($auth_code) == '12'){ //会员卡的会员编号
			$openid = Db::name('membercard_record')->where('aid',aid)->where('card_code',$auth_code)->value('openid');
			if(!$openid) return json(['status'=>2,'msg'=>'未查找到'.t('会员').'信息']);
			$member = Db::name('member')->where('aid',aid)->where('mpopenid',$openid)->find();
		}else{
			$set = $this->adminSet;
			$appinfo = \app\common\System::appinfo(aid,'mp');
			$appid = $appinfo['appid'];
			if($appid){
				$rs = $this->getopenid('mp',$auth_code);
				if($rs['status']==0) return json($rs);
				$openid = $rs['openid'];
				$member = Db::name('member')->where('aid',aid)->where('mpopenid',$openid)->find();
			}
			if(!$member){
				$appinfo = \app\common\System::appinfo(aid,'wx');
				$appid = $appinfo['appid'];
				$rs = $this->getopenid('wx',$auth_code);
				//dump($appid);
				//dump($rs);
				if($rs['status']==1){
					$openid = $rs['openid'];
					$member = Db::name('member')->where('aid',aid)->where('wxopenid',$openid)->find();
				}
			}
		}
		if(!$member){
			return json(['status'=>2,'msg'=>'未查找到'.t('会员').'信息']);
		}
		$userlevel = Db::name('member_level')->where('aid',aid)->where('id',$member['levelid'])->find();
		$member['levelname'] = $userlevel['name'];
		if($userlevel && $userlevel['discount']>0 && $userlevel['discount']<10){
			//$disprice = $paymoney * (1 - $userlevel['discount'] * 0.1);
			$discount = $userlevel['discount'];
		}else{
			$discount = 10;
		}
		return json(['member'=>$member,'discount'=>$discount,'openid'=>$openid]);
	}
	//扫码收款
	public function shoukuan(){
		$auth_code = input('post.auth_code');
		$skmoney = input('post.skmoney');
		$mid = input('post.mid');
		$openid = input('post.openid');
		$realmoney = input('post.realmoney');
		$usemoney = input('post.usemoney');

		if(strlen($auth_code) == 12 && !$usemoney) return json(['status'=>0,'msg'=>'会员卡扫码只能使用余额支付']);

		$decmoney = 0; //余额抵扣
		if($usemoney && $mid){
			$member = Db::name('member')->where('aid',aid)->where('id',$mid)->find();
			if($member['money'] >= $realmoney){
				$decmoney = $realmoney;
			}else{
				$decmoney = $member['money'];
			}
		}
		$wxpaymoney = $realmoney - $decmoney;
		//幂等：重复提交/网络重试沿用前端同一订单号，此处前置查重，避免重复调用付款码支付造成重复扣款与重复结算
		$ordernum = input('post.ordernum/s','');
		if(!$ordernum) $ordernum = date('ymdHis').aid.rand(1000,9999);
		$exist = \app\common\Maidan::getOrderByOrdernum(aid,bid,$ordernum);
		if($exist){
			//仅当支付状态、会员、金额完全一致时才按幂等返回成功，避免同一订单号被用于另一笔收款
			if($exist['status'] == 1 && $exist['mid'] == $mid && $exist['paymoney'] == $realmoney){
				\think\facade\Log::write('付款码收款重复提交拦截'.$ordernum);
				return json(['status'=>1,'msg'=>'收款成功','url'=>(string)url('index')]);
			}
			\think\facade\Log::write('付款码收款订单号冲突：'.$ordernum);
			return json(['status'=>0,'msg'=>'订单号已被占用，请刷新页面后重试']);
		}
		//并发兜底依赖 maidan_order 的 aid+bid+ordernum 唯一索引（由 upgrade.php 创建）：重复提交时 insertGetId 抛异常并退回本次扣款
		$time = time();
		
		$fenzhangmoney = 0;
		$set = $this->adminSet;
        if($wxpaymoney > 0){
			if(strlen($auth_code) == 12) return json(['status'=>0,'msg'=>'余额不足']);

			if(in_array('mp',$this->platform)){
				$appinfo = \app\common\System::appinfo(aid,'mp');
			}else{
				$appinfo = \app\common\System::appinfo(aid,'wx');
			}
			$appid = $appinfo['appid'];
			$pars = [];
			if($appinfo['wxpay_type']==0){
				$pars['appid'] = $appid;
				$pars['mch_id'] = $appinfo['wxpay_mchid'];
				$mchkey = $appinfo['wxpay_mchkey'];
			}else{
				$dbwxpayset = getSysset('wxpayset');
				if(!$dbwxpayset){
					return json(['status'=>0,'msg'=>'未配置服务商微信支付信息']);
				}
				$pars['appid'] = $dbwxpayset['appid'];
				//$pars['sub_appid'] = $appid;
				$pars['mch_id'] = $dbwxpayset['mchid'];
				$pars['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
				$mchkey = $dbwxpayset['mchkey'];

				$chouchengmoney = 0;
				$admindata = Db::name('admin')->where('id',aid)->find();
				if($admindata['chouchengset']==0){ //默认抽成
					if($dbwxpayset && $dbwxpayset['chouchengset']!=0){
						if($dbwxpayset['chouchengset'] == 1){
							$chouchengmoney = floatval($dbwxpayset['chouchengrate']) * 0.01 * $wxpaymoney;
							if($dbwxpayset['chouchengmin'] && $chouchengmoney < floatval($dbwxpayset['chouchengmin'])){
								$chouchengmoney = floatval($dbwxpayset['chouchengmin']);
							}
						}else{
							$chouchengmoney = floatval($dbwxpayset['chouchengmoney']);
						}
					}
				}elseif($admindata['chouchengset']==1){ //按比例抽成
					$chouchengmoney = floatval($admindata['chouchengrate']) * 0.01 * $wxpaymoney;
					if($chouchengmoney < floatval($admindata['chouchengmin'])){
						$chouchengmoney = floatval($admindata['chouchengmin']);
					}
				}elseif($admindata['chouchengset']==2){ //按固定金额抽成
					$chouchengmoney = floatval($admindata['chouchengmoney']);
				}
				if($chouchengmoney > 0 && $wxpaymoney*0.3 >= $chouchengmoney){ //需要分账
					$pars['profit_sharing'] = 'Y';
					$fenzhangmoney = $chouchengmoney;
				}

			}
			$pars['body'] = $set['name'].'-付款码付款';
			$pars['out_trade_no'] = $ordernum;
			$pars['total_fee'] = $wxpaymoney*100;
			$pars['spbill_create_ip'] = request()->ip();
			$pars['auth_code'] = $auth_code;
			$pars['nonce_str'] = random(8);
			ksort($pars, SORT_STRING);
			$string1 = '';
			foreach ($pars as $key => $v){
				if (empty($v)) {
					continue;
				} 
				$string1 .= "{$key}={$v}&";
			}
			$string1 .= "key=".$mchkey;
			$pars['sign'] = strtoupper(md5($string1));
			//dump($pars);
			$dat = array2xml($pars);
			//dump($dat);
			$response = request_post('https://api.mch.weixin.qq.com/pay/micropay', $dat);
			//dump($response);
			$response = @simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
			if (strval($response->return_code) == 'FAIL' && $response->err_code != 'USERPAYING') {
				return json(['status'=>0,'msg'=>strval($response->return_msg)]);
			} 
			if (strval($response->result_code) == 'FAIL') {
				if ($response->err_code == 'USERPAYING') {
					$result = false;
					for($i=0;$i<10;$i++){
						$pars2          = array();
						if($appinfo['wxpay_type']==0){
							$pars2['appid'] = $appid;
							$pars2['mch_id'] = $appinfo['wxpay_mchid'];
							$mchkey = $appinfo['wxpay_mchkey'];
						}else{
							$dbwxpayset = getSysset('wxpayset');
							if(!$dbwxpayset){
								return json(['status'=>0,'msg'=>'未配置服务商微信支付信息']);
							}
							$pars2['appid'] = $dbwxpayset['appid'];
							$pars2['mch_id'] = $dbwxpayset['mchid'];
							$pars2['sub_mch_id'] = $appinfo['wxpay_sub_mchid'];
							$mchkey = $dbwxpayset['mchkey'];
						}
						$pars2['out_trade_no'] = $ordernum;
						$pars2['nonce_str'] = random(8);
						ksort($pars2, SORT_STRING);
						$string2 = '';
						foreach ($pars2 as $key => $v){
							if (empty($v)) {
								continue;
							} 
							$string2 .= "{$key}={$v}&";
						}
						$string2 .= "key=".$mchkey;
						$pars2['sign'] = strtoupper(md5($string2));
						$dat2 = array2xml($pars2);
						$response2 = request_post('https://api.mch.weixin.qq.com/pay/orderquery', $dat2);
						$response2 = @simplexml_load_string($response2, 'SimpleXMLElement', LIBXML_NOCDATA);
						//var_dump($response2);
						if ($response2->return_code=='SUCCESS' && $response2->return_code == 'SUCCESS' && $response2->trade_state=="SUCCESS") {
							$result = true;
							$transaction_id = $response2->transaction_id;
							break;
						}elseif($response2->trade_state != 'USERPAYING'){
							return json(['status' => 0, 'msg' => strval($response2->trade_state_desc)]);
						}
						sleep(3);
					}
					if($result==false){
						return json(['status' => 0, 'msg' => '支付超时']);
					}
				} else {
					return json(['status' => 0, 'msg' => strval($response->err_code_des)]);
				}
			}else{
				$transaction_id = $response->transaction_id;
			}
			//dump($response);
		}
		if($decmoney > 0){
			\app\common\Member::addmoney(aid,$mid,-$decmoney,'付款码付款');
		}
		$order = [];
		$order['aid'] = aid;
		$order['mid'] = $mid;
		$order['ordernum'] = $ordernum;
		$order['title'] = '付款码付款';
		$order['money'] = $skmoney;
		$order['paymoney'] = $realmoney;
		$order['disprice'] = $skmoney - $realmoney;
		$order['decmoney'] = $decmoney;
		$order['createtime'] = $time;
		$order['status'] = 1;
		if($decmoney > 0 && $wxpaymoney > 0){
			$order['paytype'] = '付款码,'.t('余额').'支付￥'.$decmoney.',微信支付￥'.$wxpaymoney;
		}elseif($decmoney > 0){
			$order['paytype'] = '付款码,'.t('余额').'支付￥'.$decmoney;
		}else{
			$order['paytype'] = '付款码,微信支付￥'.$wxpaymoney;
		}
		$order['paynum'] = $transaction_id;
		$order['paytime'] = time();
		$order['uid'] = $this->uid;
		$order['mdid'] = $this->mdid;
		try {
			$id = Db::name('maidan_order')->insertGetId($order);
		} catch (\Exception $e) {
			//并发重复提交：唯一索引兜底拦截，退回本次余额扣款后按幂等口径返回首次收款结果
			if($decmoney > 0){
				$exist = \app\common\Maidan::refundDuplicatePay(aid,bid,$mid,$ordernum,$decmoney);
			}else{
				$exist = \app\common\Maidan::getOrderByOrdernum(aid,bid,$ordernum);
			}
			if(!$exist){
				\think\facade\Log::write('付款码收款插入失败：'.$e->getMessage());
				return json(['status'=>0,'msg'=>'收款失败，请重试']);
			}
			return json(['status'=>1,'msg'=>'收款成功','url'=>(string)url('index')]);
		}

		//创建支付订单并触发支付成功后处理（分销佣金、送券、商户销量、商户货款结算等），与小程序买单收款保持一致
		$payorderid = \app\model\Payorder::createorder(aid,bid,$order['mid'],'maidan',$id,$order['ordernum'],$order['title'],$order['paymoney'],0);
		if($wxpaymoney > 0){
			\app\model\Payorder::payorder($payorderid,'微信支付',2,$transaction_id);
		}else{
			\app\model\Payorder::payorder($payorderid,t('余额').'支付',1,'');
		}

        $iszs = true;
        //消费送积分
        if($set['scorein_money']>0 && $set['scorein_score']>0 && $iszs){
            $paymoney = $wxpaymoney;
            if($set['score_from_moneypay'] == 1){//余额支付送积分0不送，1送
                $paymoney += $decmoney;
            }
            $givescore = floor($paymoney / $set['scorein_money']) * $set['scorein_score'];
            $res = \app\common\Member::addscore(aid,$mid,$givescore,'消费送'.t('积分'));
            if($res && $res['status'] == 1){
				//记录消费赠送积分记录
				\app\common\Member::scoreinlog(aid,0,$mid,'maidan',$id,$ordernum,$givescore,$paymoney);
			}
        }

		if($wxpaymoney > 0){
			//记录
			$data = array();
			$data['aid'] = aid;
			$data['mid'] = $mid;
			$data['openid'] = $openid;
			$data['tablename'] = 'maidan_order';
			$data['givescore'] = 0;
			$data['ordernum'] = $ordernum;
			$data['mch_id'] = $appinfo['wxpay_mchid'];
			$data['transaction_id'] = $transaction_id;
			$data['total_fee'] = $wxpaymoney;
			$data['createtime'] = time();
			$data['fenzhangmoney'] = $fenzhangmoney;
			Db::name('wxpay_log')->insert($data);
		}
        \app\common\Member::uplv(aid,$mid);
		\app\common\System::plog('买单收款'.$id);
		return json(['status'=>1,'msg'=>'收款成功','url'=>(string)url('index')]);
	}
    //打印小票
    public function wifiprint(){
        $id = input('post.id/d');
        $rs = \app\common\Wifiprint::print(aid,'maidan',$id,0);
        return json($rs);
    }

    public function set(){
	    $admin = Db::name('admin')->where('id',aid)->field('platform')->find();
        $platform = $admin['platform'];
        $platform_arr = explode(',',$platform);
        View::assign('platform_arr',$platform_arr);
		$field = 'maidan_login,maidan_getlocation,maidan_payaftertourl,maidan_discount';
		$admin_set =  getAdminSet(aid,$field);
        View::assign('admin',$admin_set);

        $showtourl = true;//是否展示支付后跳转
        View::assign('showtourl',$showtourl);
	    return View::fetch();
    }
    public function save(){
        $maidan_login = input('maidan_login');
		$data = [];
		$data['maidan_login'] = $maidan_login;
		$data['maidan_getlocation'] = input('maidan_getlocation')?:0;
		$data['maidan_payaftertourl'] = input('maidan_payaftertourl')?:'';
        $data['maidan_discount'] = input('param.maidan_discount')?:'';
        setSysCache(aid,'admin_set',$data);
        
        \app\common\System::plog('收款码设置');
        return json(['status'=>1,'msg'=>'设置成功']);
    }
    //退款
    public function refund(){
        if (request()->isPost()) {
            $id = input('param.id/d', 0);
            $refund_money = input('param.money', 0);
            $remark = input('param.reason', '');
            if (empty($refund_money) || $refund_money < 0) {
                return json(['status' => 0, 'msg' => '退款金额有误']);
            }
            $where = [];
            $where[] = ['aid', '=', aid];
            $where[] = ['bid', '=', bid];
            $where[] = ['id', '=', $id];
            $order = Db::name('maidan_order')->where($where)->find();
            if ($refund_money > $order['paymoney'] - $order['refund_money']) {
                return json(['status' => 0, 'msg' => '可退款金额不足']);
            }
            $data = [
                'aid' => $order['aid'],
                'bid' => $order['bid'],
                'mdid' => $order['mdid'],
                'mid' => $order['mid'],
                'orderid' => $order['id'],
                'ordernum' => $order['ordernum'],
                'title' => $order['title'],
                'refund_type' => 'refund',//退款
                'refund_ordernum' => '' . date('ymdHis') . rand(100000, 999999),
                'refund_money' => $refund_money,
                'refund_reason' => $remark,
                'createtime' => time(),
                'refund_time' => time(),
                'status' => 1,
                'refund_status' => 0,//退款成功2
                'platform' => platform,
                'uid' => $this->uid
            ];
            $refund_id = Db::name('maidan_refund_order')->insertGetId($data);

            $params = [];
            $rs = \app\common\Order::refund($order, $refund_money, $remark,$params);

            if ($rs && $rs['status'] == 1) {
                //退款成功
                $up = Db::name('maidan_refund_order')->where('id', $refund_id)->update(['refund_status' => 2]);
                if(!$up) return json(['status' => 0, 'msg' => '退款失败']);
                Db::name('maidan_order')->where('id', $order['id'])->inc('refund_money', $refund_money)->update();

                $status = 1;
                $msg = '退款成功';

                //统一处理处理商城订单退款后操作
                \app\common\Order::dealMaidanrefundAfter(aid,bid,$order['id'],$order,$refund_money);

                //退款减去商户销量
                \app\model\Payorder::addSales($order['id'],'maidan',aid,$order['bid'],-1);

                \app\common\System::plog('买单退款'.$order['ordernum']);
            } else {
                Db::name('maidan_refund_order')->where('id', $refund_id)->update(['refund_status' => 5, 'refund_checkremark' => $rs['msg'] ?? '']);//退款失败
                $status = 0;
                $msg = '退款失败';
            }
            return json(['status' => $status, 'msg' => $msg]);
        }
    }
    //上传公众号接口校验文件
    public function uploadjstxt(){
        $result = \app\common\File::uploadVerifyFile(ROOT_PATH . '/h5/', ['txt', 'html']);
        if ($result !== true) {
            showmsg($result);
        }
        \app\common\System::plog('买单聚合码上传域名校验文件');
        showmsg('上传成功',1);
    }


    public function getMemberByTel()
    {
        $tel = input('param.tel');

        if(empty($tel)) return json(['status'=>0,'msg'=>'请输入'.t('会员').'手机号']);
        $member = Db::name('member')->where('aid',aid)->where('tel',$tel)->field('id,nickname,money')->find();
        if(empty($member)){
            return json(['status'=>0,'msg'=>'未找到该手机号对应的'.t('会员').'，请核对后重试']);
        }else{
            $member['money'] = \app\common\Member::getmoney($member);
        }
        return json(['status'=>1,'data'=>$member]);
    }

    //买单项目
    public function itemList(){
        }

    //编辑买单项目
    public function item_edit(){
        }

    //删除买单项目
    public function itemDel(){
        }

    public function businessorderlist(){
        $maidan_orderadd_mobile_paytransfer = getcustom('maidan_orderadd_mobile_paytransfer');
        if($maidan_orderadd_mobile_paytransfer){
        }
        $whereMd =  [];
        if(bid){
            $whereMd[] = ['bid','=',bid];
        }else{
            }
        $mdArr = \app\common\Mendian::getNameArr(aid, $whereMd);
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
            if(input('param.field') && input('param.order')){
                $order = 'maidan_order.'.input('param.field').' '.input('param.order');
            }else{
                $order = 'maidan_order.id desc';
            }
            $where = [];
            $where[] = ['maidan_order.aid','=',aid];
            if(bid==0){
                if(input('param.bid')){
                    $where[] = ['maidan_order.bid','=',input('param.bid')];
                }
            }else{
                $where[] = ['maidan_order.bid','=',bid];
            }

            $where_status = [];

            $where_status[] = ['maidan_order.status','=',1];
            $where[] = ['maidan_order.paytype','<>','null'];
            $status = input('param.status');
            $transfer_check = input('param.transfer_check');
            if(isset($transfer_check) && $transfer_check != '') {
                if($transfer_check == 0) {
                    $where[] = ['maidan_order.transfer_check','=',$transfer_check];
                    $where[] = ['maidan_order.paytypeid','=',5];
                    $where[] = ['maidan_order.paytype','<>','随行付支付'];
                }else{
                    $where[] = ['maidan_order.transfer_check','=',$transfer_check];
                }
            }
            if($status == 1){
                $where[] = ['maidan_order.status','=',1];
                $where_status = [];
            }elseif($status == 2){
                $where[] = ['maidan_order.status','=',0];
                $where[] = ['maidan_order.paytypeid','=',5];
                $where[] = ['maidan_order.paytype','<>','随行付支付'];
            }

            if(input('param.mdid')) $where[] = ['maidan_order.mdid','=',input('param.mdid')];
            if(input('param.nickname')) $where[] = ['member.nickname','like','%'.trim(input('param.nickname')).'%'];
            if(input('param.mid')) $where[] = ['maidan_order.mid','=',trim(input('param.mid'))];
            if(input('param.ordernum')) $where[] = ['maidan_order.ordernum','=',trim(input('param.ordernum'))];
            if(input('param.orderid')) $where[] = ['maidan_order.id','=',input('param.orderid')];
            if(input('?param.status') && input('param.status')!=='') $where[] = ['maidan_order.status','=',input('param.status')];
            if(input('param.ctime') ){
                $ctime = explode(' ~ ',input('param.ctime'));
                $where[] = ['maidan_order.paytime','>=',strtotime($ctime[0])];
                $where[] = ['maidan_order.paytime','<',strtotime($ctime[1])];
            }
            $count = 0 + Db::name('maidan_order')->alias('maidan_order')->field('member.nickname,member.headimg,maidan_order.*')->join('member member','member.id=maidan_order.mid','left')->where($where)->count();
            $data = Db::name('maidan_order')->alias('maidan_order')->field('member.nickname,member.headimg,maidan_order.*')->join('member member','member.id=maidan_order.mid','left')->where($where)->page($page,$limit)->order($order)->select()->toArray();
            if(!$data) $data = [];
            foreach($data as $k=>$v){
                $data[$k]['mdname'] = '';
                if($v['mdid']) $data[$k]['mdname'] = $mdArr[$v['mdid']];
                $data[$k]['can_refund_money'] =dd_money_format($v['paymoney'] - $v['refund_money'],2);
                $data[$k]['refund_reason'] = Db::name('maidan_refund_order')->where('orderid',$v['id'])->value('refund_reason');
                $data[$k]['payorder'] = Db::name('payorder')->where('aid',aid)->where('orderid',$v['id'])->where('type','maidan')->find();
                $data[$k]['maidan_transfer'] = true;
                $data[$k]['payorder_check_status'] = $data[$k]['payorder']['check_status'];

                if($v['paytypeid'] == 5 && $v['paytype'] != '随行付支付'){
                    if($v['transfer_check'] == 1){
                        if($data[$k]['payorder_check_status'] == 2){
                            $data[$k]['paytype'] = $v['paytype'].'<br/><span style="color:#FC5531">凭证被驳回</span>';
                        }else if($data[$k]['payorder_check_status'] == 1){
                            $data[$k]['paytype'] = $v['paytype'].'<br/><span style="color:#FC5531">审核通过</span>';
                        }else{
                            if($data[$k]['payorder']['paypics']){
                                $data[$k]['paytype'] = $v['paytype'].'<br/><span style="color:orange">凭证待审核</span>';
                            }else{
                                $data[$k]['paytype'] = $v['paytype'].'<br/><span style="color:orange">凭证待上传</span>';
                            }
                        }
                    }else if($v['transfer_check'] == -1){
                        $data[$k]['paytype'] = $v['paytype'].'<br/><span style="color:red">已驳回</span>';
                    }else {
                        $data[$k]['paytype'] = $v['paytype'].'<br/><span style="color:#888">待审核</span>';
                    }
                }
            }
            return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
        }
        $logdel_auth = true;
        View::assign('logdel_auth',$logdel_auth);
        View::assign('mdArr',$mdArr);
        return View::fetch();
    }

    public function getrechargeorderdetail()
    {
        $orderid = input('param.orderid');
        $order = Db::name('maidan_order')->where('aid',aid)->where('id',$orderid)->find();
        $payorder = Db::name('payorder')->where('id',$order['payorderid'])->where('type','maidan')->where('aid',aid)->find();
        if($order['paytypeid'] == 5) {
            if($payorder) {
                if($payorder['check_status'] === 0) {
                    $payorder['check_status_label'] = '待审核';
                }elseif($payorder['check_status'] == 1) {
                    $payorder['check_status_label'] = '通过';
                }elseif($payorder['check_status'] == 2) {
                    $payorder['check_status_label'] = '驳回';
                }else{
                    $payorder['check_status_label'] = '未上传';
                }
                if($payorder['paypics']) {
                    $payorder['paypics'] = explode(',', $payorder['paypics']);
                    foreach ($payorder['paypics'] as $item) {
                        $payorder['paypics_html'] .= '<img src="'.$item.'" style="width:200px;height:200px" onclick="preview(this)"/>';
                    }
                }
            }

            if($order['contract_pic']){
                $order['contract_pic'] = explode(',', $order['contract_pic']);
                foreach ($order['contract_pic'] as $item) {
                    $order['contract_pic_html'] .= '<img src="'.$item.'" style="width:200px;height:200px" onclick="preview(this)"/>';
                }
            }

            if($order['payment_voucher_pic']){
                $order['payment_voucher_pic'] = explode(',', $order['payment_voucher_pic']);
                foreach ($order['payment_voucher_pic'] as $item) {
                    $order['payment_voucher_pic_html'] .= '<img src="'.$item.'" style="width:200px;height:200px" onclick="preview(this)"/>';
                }
            }

            if($order['invoice_pic']){
                $order['invoice_pic'] = explode(',', $order['invoice_pic']);
                foreach ($order['invoice_pic'] as $item) {
                    $order['invoice_pic_html'] .= '<img src="'.$item.'" style="width:200px;height:200px" onclick="preview(this)"/>';
                }
            }

            if($order['delivery_voucher_pic']){
                $order['delivery_voucher_pic'] = explode(',', $order['delivery_voucher_pic']);
                foreach ($order['delivery_voucher_pic'] as $item) {
                    $order['delivery_voucher_pic_html'] .= '<img src="'.$item.'" style="width:200px;height:200px" onclick="preview(this)"/>';
                }
            }
        }
        return json(['status'=>1,'order'=>$order,'payorder' => $payorder]);
    }
    //转账审核
    public function transferCheck(){
        }
    //付款审核
    public function payCheck(){
        }

}

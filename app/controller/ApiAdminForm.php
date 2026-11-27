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

//表单提交记录
namespace app\controller;
use think\facade\Db;
class ApiAdminForm extends ApiAdmin
{	
	
	public function formlog(){
		$pagenum = input('post.pagenum');
        $st = input('post.st');
		if(!$pagenum) $pagenum = 1;
		$pernum = 20;
		$where = [];
		$where[] = ['aid','=',aid];

        if(false){}else{
            $where[] = ['bid','=',bid];
        }
		if(!input('?param.st') || $st === ''){
			$st = 'all';
		}
		if($st == 'all'){
			
		}elseif($st == '0'){
			$where[] = ['status','=',0];
			$where[] = Db::raw('payorderid is null or paystatus=1');
		}elseif($st == '1'){
			$where[] = ['status','=',1];
		}elseif($st == '2'){
			$where[] = ['status','=',2];
		}elseif($st == '10'){
			$where[] = ['status','=',0];
			$where[] = ['paystatus','=',0];
			$where[] = ['payorderid','<>',''];
		}elseif($st == '3'){
            $where[] = ['status','=',3];
        }elseif($st == '4'){
            $where[] = ['status','=',4];
        }elseif($st == '5'){
            $where[] = ['status','=',5];
        }
		
		if(input('post.keyword')){
			$where[] = ['title|form0|form1|form2|form3|form4|form5|form6|form7|form8|form9|form10','like','%'.input('param.keyword').'%'];
		}

		//$where['status'] = 1;
		$datalist = Db::name('form_order')->field('*,from_unixtime(createtime)createtime,from_unixtime(paytime)paytime')->where($where)->page($pagenum,$pernum)->order('id desc')->select()->toArray();
		if(!$datalist) $datalist = [];

        $r_data = [];
        $r_data['status'] = 1;
        $r_data['data'] = $datalist;

        if(request()->isPost()){
            return $this->json($r_data);
        }

		$count = Db::name('form_order')->where($where)->count();
		$rdata = [];
		$rdata['count'] = $count;
		$rdata['datalist'] = $datalist;
		$rdata['pernum'] = $pernum;
		$rdata['st'] = $st;
		return $this->json($rdata);
	}
	//表单提交记录
	public function formdetail(){
		$id = input('param.id/d');

		$where = [];
		$where[] = ['id','=',$id];
		$where[] = ['aid','=',aid];
        if(false){}else{
            $where[] = ['bid','=',bid];
        }
		$detail = Db::name('form_order')->where($where)->find();
		if(!$detail) return $this->json(['status'=>-4,'msg'=>'记录不存在']);
		$detail['paytime'] = date('Y-m-d H:i:s',$detail['paytime']);
		$detail['createtime'] = date('Y-m-d H:i:s',$detail['createtime']);
		$member = Db::name('member')->where('id',$detail['mid'])->find();
		$detail['headimg'] = $member['headimg'];
		$detail['nickname'] = $member['nickname'];

		$form = Db::name('form')->where('aid',aid)->where('id',$detail['formid'])->find();
		$formcontent = json_decode($form['content'],true);
		if($formcontent){
			foreach($formcontent as $k=>$v){
	            if($v['key'] == 'upload_pics'){
					$pics = $detail['form'.$k];
					if($pics){
						$detail['form'.$k] = explode(",",$pics);
					}
				}
			}
		}

        $detail['yx_order_discount_rand'] = false;
        $detail['show_reply_content'] = 0;//显示回复内容
        $rdata = [];
		$rdata['form'] = $form;
		$rdata['formcontent'] = $formcontent;
		$rdata['detail'] = $detail;
		return $this->json($rdata);
	}
	//改状态
	public function formsetst(){
		$id = input('param.id/d');
		$st = input('param.st/d');
		$istuikuan = input('post.istuikuan/d');
		$istuikuan = 1;

		$where = [];
		$where[] = ['id','=',$id];
		$where[] = ['aid','=',aid];
        if(false){}else{
            $where[] = ['bid','=',bid];
        }
        //验证aid和bid 控制权限
		$order = Db::name('form_order')->where($where)->find();
		if(!$order) return json(['status'=>0,'msg'=>'记录不存在']);

        Db::startTrans();
		$rs = \app\common\Form::processStatusChange(aid,$order, $st, $istuikuan, input('post.reason'), [
			'bid' => bid,
			'uid' => $this->uid,
			'mdid' => empty($this->user['mdid']) ? 0 : $this->user['mdid'],
			'reply_content' => input('param.reply_content'),
		]);
		if($rs['status'] == 0){
			return json(['status'=>0,'msg'=>$rs['msg']]);
		}
        Db::commit();
        return json(['status'=>1,'msg'=>'操作成功']);
	}
	//删除
	public function formdel(){
		$id = input('param.id/d');
		$where = [];
		$where[] = ['id','=',$id];
		$where[] = ['aid','=',aid];
        if(false){}else{
            $where[] = ['bid','=',bid];
        }
		$order = Db::name('form_order')->where($where)->find();
        if(!$order) return json(['status'=>0,'msg'=>'记录不存在']);

        Db::name('form_order')->where($where)->delete();
        \app\common\System::plog('手机端后台-删除表单'.$order['id']);
		return json(['status'=>1,'msg'=>'删除成功']);
	}

    /**
     * 自定义表单退款
     * 退款状态枚举值 3退款待审核、4已退款、5退款驳回
     * 功能24.2 https://doc.weixin.qq.com/doc/w3_AT4AYwbFACwCNksKQgd84TG2sRc7J?scode=AHMAHgcfAA00tGoj7pAeYAOQYKALU
     * @author: liud
     * @time: 2026/2/25 10:10
     */
    public function refundCheck(){
        $user_bquanxian = getcustom('user_bquanxian');
        $admin_user_business_range = getcustom('admin_user_business_range');
        }
}
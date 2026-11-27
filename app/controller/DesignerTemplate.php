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
// | 页面模板
// +----------------------------------------------------------------------
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class DesignerTemplate extends Common
{
    public function index()
    {
        $where = [];
        if (input('param.name')) {
            $where[] = ['name', 'like', '%'.input('param.name').'%'];
        }
        if (bid>0) {
            $where[] = ['type', 'in', [0,1]];
        }

        //主坑位ID
        $zhu_aid = Db::name('admin_user')->where('isadmin',2)->value('aid');

        $order = Db::raw('sort desc,if(type=0,999,type),id');
        $count = 0 + Db::name('designer_template')->where($where)->count();
        if(request()->isAjax()){
            $page = input('param.page');
            $limit = input('param.limit');
			$data = Db::name('designer_template')->where($where)->page($page,$limit)->order($order)->select()->toArray();

            if($data){
                foreach ($data as &$v){
                    $v['designerpage_id'] = Db::name('designerpage')->where('aid',$zhu_aid)->where('template_id',$v['id'])->value('id');
                }
                unset($v);
            }

			return json(['code'=>0,'msg'=>'查询成功','count'=>$count,'data'=>$data]);
		}
		$datalist = Db::name('designer_template')->where($where)->limit(10)->order($order)->select()->toArray();

		View::assign('zhu_aid',$zhu_aid);
		View::assign('count',$count);
		View::assign('datalist',$datalist);
        return View::fetch();
    }

	//预览
	public function preview(){
		$id = input('param.id/d');
		if($id){
            $where = [];
            $where[] = ['id','=',$id];
			$info = Db::name('designer_template')->where($where)->find();
		}

		$pagedata= $info['content'] && json_decode($info['content']) ? $info['content'] : '[]';
		$pagedata = \app\common\System::initpagecontent($pagedata,aid,-1);
		$pageinfo= $info['pageinfo'] && json_decode($info['pageinfo']) ? $info['pageinfo'] : "[{id:'M0000000000000',temp:'topbar',params:{title:'',desc:'',img:'',kw:'',footer:'1',footermenu:'', floatico:'0',floatstyle:'right',floatwidth:'30px',floattop:'100px',floatimg:'',floatlink:''}}]";
		$sysset = $this->adminSet;
		if($info['bid']!=0){
			$business = Db::name('business')->where('aid',aid)->where('id',$info['bid'])->find();
			$sysset['name'] = $business['name'];
			$sysset['logo'] = $business['logo'];
		}
        $dc = getcustom('restaurant') ? 1 : 0;
        View::assign('dc',$dc);
		View::assign('info',$info);
		View::assign('pagedata',$pagedata);
		View::assign('pageinfo',$pageinfo);
		View::assign('sysset',$sysset);
		return View::fetch();
	}

    /**
     * 同步模板
     */
    public function sync()
    {
        set_time_limit(0);
        @ini_set('memory_limit', '-1');

        // 读取JSON内容
        $filename = ROOT_PATH . 'static/designer_template.json';
        if (!file_exists($filename)) {
            return json(['status' => 0, 'msg' => '同步失败']);
        }
        $fp = fopen($filename, 'r');
        $json = fread($fp, filesize($filename));
        fclose($fp);

        $pageList = json_decode($json, true);

        $pageData = [];
        $designerpage_data = [];

        // 截断表
        Db::name('designer_template')->delete(true);

        foreach ($pageList as $page) {
            // 如果页面名称不存在，则跳过
            if (empty($page['name'])) {
                continue;
            }
            // 页面信息
            $this->syncImages($page['pageinfo']);
            // 页面内容
            $this->syncImages($page['content']);
            $pageData = [
                'name' => $page['name'],
                'pageinfo' => $page['pageinfo'],
                'content' => $page['content'],
                'type' => $page['type'] ?? 0,
                'sort' => $page['sort'] ?? 0,
                'remark' => $page['remark'] ?? '',
                'createtime' => time(),
                'updatetime' => time(),
            ];

            // 插入新数据
            $template_id = Db::name('designer_template')->insertGetId($pageData);

            $designerpage_data[] = [
                'aid' => aid,
                'name' => $page['name'],
                'pageinfo' => $page['pageinfo'],
                'content' => $page['content'],
                'template_id' => $template_id,
                'ishome' => 0,
                'createtime' => time(),
                'updatetime' => time()
            ];
        }

        // 截断表
        $where_designerpage = [];
        $where_designerpage[] = ['aid','=',aid];
        $where_designerpage[] = ['template_id','>',0];
        Db::name('designerpage')->where($where_designerpage)->delete(true);
        // 插入新数据
        Db::name('designerpage')->insertAll($designerpage_data);
        \app\common\System::plog('页面模板同步');
        return json(['status' => 1, 'msg' => '同步成功']);
    }

    public function apply()
    {
        $id = input('id/d');
        $template = Db::name('designer_template')->where('id', $id)->find();
        if (empty($template)) {
            return json(['status' => 0, 'msg' => '应用失败']);
        }
        // 页面类型
        $type = input('type', 0);

        $page = [
            'aid' => aid,
            'bid' => bid,
            'name' => $template['name'],
            'pageinfo' => $template['pageinfo'],
            'content' => $template['content'],
            'createtime' => time(),
            'updatetime' => time()
        ];
        if ($type == 2) { // 会员中心
            $page['ishome'] = 2;
        } elseif ($type == 1) { // 首页
            $page['ishome'] = 1;
        } else { // 普通页面
            $page['ishome'] = 0;
        }
        
        $pageId = Db::name('designerpage')->insertGetId($page);
        if (!$pageId) {
            return json(['status' => 0, 'msg' => '应用失败']);
        }
        if ($type > 0) {
            Db::name('designerpage')->where('aid',aid)->where('bid',bid)->where('id','<>',$pageId)->where('ishome',$page['ishome'])->update(['ishome'=>0]);
            if ($type == 2) {
                \app\common\System::plog("使用页面模板{$id}替换会员中心");
            } else {
                \app\common\System::plog("使用页面模板{$id}替换首页");
            }
        } else {
            \app\common\System::plog("使用页面模板{$id}创建页面{$pageId}");
        }

        return json(['status' => 1, 'msg' => '应用成功', 'id' => $pageId]);
    }

    /**
     * 同步图片链接
     */
    private function syncImages(&$content)
    {
        // 处理JSON中转义的斜杠 \/ → /
//        $content = str_replace('\/', '/', $content);
        $content = json_encode(json_decode($content, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // 替换模板里的域名占位符
        $content = str_replace('{PRE_URL}', PRE_URL, $content);

        preg_match_all('/https?:\/\/[^\s"\']+\.(jpg|jpeg|png|gif|webp|bmp|svg)/i', $content, $matches);

        // 如果无匹配项，则不做处理
        if (empty($matches[0])) {
            return;
        }

        // 兼容旧格式模板：替换主站域名
        $content = str_replace('https://v2d.diandashop.com', PRE_URL, $content);

        foreach ($matches[0] as $image) {
            // 忽略静态图片
            if (str_contains($image, '/static/')) {
                continue;
            }
            // 外链图片转本地模板图目录
            $content = str_replace($image, PRE_URL . \app\common\System::templateImgPath($image), $content);
        }
    }
}
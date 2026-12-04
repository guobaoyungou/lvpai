<?php
/**
 * AI照相馆 · 适合标签管理
 * 标签用于主题模板的人群定位（photo_theme.tag_id 单选关联），按 aid 租户隔离。
 */
namespace app\controller;

use think\facade\Db;
use think\facade\View;

class PhotoTag extends Common
{
    /** 标签列表 */
    public function index()
    {
        if (request()->isAjax()) {
            $where = [['aid', '=', aid]];
            if (input('param.keyword')) $where[] = ['name', 'like', '%' . input('param.keyword') . '%'];
            $field = input('param.field', '');
            $direction = strtolower(input('param.order', '')) === 'asc' ? 'asc' : 'desc';
            $order = in_array($field, ['id', 'name', 'sort', 'status', 'createtime'], true)
                ? $field . ' ' . $direction : 'sort desc,id asc';
            $list = Db::name('photo_tag')->where($where)->order($order)->limit(200)->select()->toArray();
            $count = Db::name('photo_tag')->where($where)->count();
            $tagIds = array_map('intval', array_column($list, 'id'));
            $used = $tagIds ? Db::name('photo_theme')->where('aid', aid)
                ->where('tag_id', 'in', $tagIds)->group('tag_id')->column('COUNT(*)', 'tag_id') : [];
            foreach ($list as &$row) {
                $row['theme_count'] = isset($used[$row['id']]) ? intval($used[$row['id']]) : 0;
            }
            unset($row);
            return json(['code' => 0, 'msg' => '查询成功', 'count' => $count, 'data' => $list]);
        }
        return View::fetch();
    }

    /** 新增/编辑（弹窗） */
    public function edit()
    {
        $id = input('param.id/d', 0);
        if ($id) {
            $info = Db::name('photo_tag')->where('aid', aid)->where('id', $id)->find();
            if (!$info) return json(['status' => 0, 'msg' => '标签不存在']);
        } else {
            $info = ['id' => '', 'name' => '', 'sort' => 0, 'status' => 1];
        }
        View::assign('info', $info);
        return View::fetch();
    }

    /** 保存 */
    public function save()
    {
        $info = input('post.info/a', []);
        $id = intval(isset($info['id']) ? $info['id'] : 0);
        unset($info['id']);
        $info['name'] = trim((string)(isset($info['name']) ? $info['name'] : ''));
        if ($info['name'] === '') return json(['status' => 0, 'msg' => '请填写标签名称']);
        if (mb_strlen($info['name']) > 50) return json(['status' => 0, 'msg' => '标签名称不能超过50个字']);
        $info['sort'] = intval(isset($info['sort']) ? $info['sort'] : 0);
        $info['status'] = intval(isset($info['status']) ? $info['status'] : 1);
        if (!in_array($info['status'], [0, 1], true)) return json(['status' => 0, 'msg' => '状态错误']);
        $dup = Db::name('photo_tag')->where('aid', aid)->where('name', $info['name']);
        if ($id > 0) $dup->where('id', '<>', $id);
        if ($dup->count()) return json(['status' => 0, 'msg' => '标签名称已存在']);
        $now = time();
        if ($id > 0) {
            $exists = Db::name('photo_tag')->where('aid', aid)->where('id', $id)->find();
            if (!$exists) return json(['status' => 0, 'msg' => '标签不存在']);
            $info['updatetime'] = $now;
            Db::name('photo_tag')->where('aid', aid)->where('id', $id)->update($info);
        } else {
            $info['aid'] = aid;
            $info['createtime'] = $now;
            $info['updatetime'] = $now;
            Db::name('photo_tag')->insert($info);
        }
        \app\common\System::plog(($id ? '编辑' : '添加') . 'AI照相馆适合标签' . ($id ? $id : '') . '（' . $info['name'] . '）');
        return json(['status' => 1, 'msg' => '保存成功']);
    }

    /** 启停 */
    public function setst()
    {
        $id = input('post.id/d');
        $status = input('post.st/d') ? 1 : 0;
        if (!$id) return json(['status' => 0, 'msg' => '参数错误']);
        $result = Db::name('photo_tag')->where('aid', aid)->where('id', $id)
            ->update(['status' => $status, 'updatetime' => time()]);
        if (!$result) return json(['status' => 0, 'msg' => '标签不存在']);
        \app\common\System::plog('AI照相馆适合标签' . ($status ? '启用' : '停用') . '，ID：' . $id);
        return json(['status' => 1, 'msg' => ($status ? '启用' : '停用') . '成功']);
    }

    /** 删除（已被主题引用时阻止） */
    public function del()
    {
        $ids = array_filter(array_map('intval', (array)input('post.ids/a', [])));
        if (!$ids) return json(['status' => 0, 'msg' => '参数错误']);
        $ids = Db::name('photo_tag')->where('aid', aid)->where('id', 'in', $ids)->column('id');
        if (!$ids) return json(['status' => 0, 'msg' => '标签不存在']);
        $used = Db::name('photo_theme')->where('aid', aid)->where('tag_id', 'in', $ids)->count();
        if ($used > 0) {
            return json(['status' => 0, 'msg' => '所选标签已被 ' . $used . ' 个主题引用，请先在主题模板中取消使用后再删除']);
        }
        Db::name('photo_tag')->where('aid', aid)->where('id', 'in', $ids)->delete();
        \app\common\System::plog('删除AI照相馆适合标签' . implode(',', $ids));
        return json(['status' => 1, 'msg' => '删除成功']);
    }
}

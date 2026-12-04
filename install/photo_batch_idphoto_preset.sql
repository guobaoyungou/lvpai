-- ------------------------------------------------------------------
-- 「AI证照示例批量生成（证件照模板）」任务预置（幂等，可重复执行）
-- 目标库 eivie_cn，aid=1
-- 目的：创作 → 批量生成 预置一条证照模式任务：
--       模特池 3 位（含 2026-12-03 新增红衣女模特 pool_model_3.jpg），
--       模型 GPT Image 2 - Image To Image（ai_model id=59，kie 协议），
--       范围=证件照分类(36)，启动后为 49 个上架证件照模板逐类生成示例成品
--       并写回模板 cover（补齐「45 个模板缺样片封面」运营待办）。
-- 执行器改造：PhotoBatchRun::runIdPhotoWorker（scope 命中「证件照」自动进入证照模式）
-- 幂等：按 aid+name 判存，存在则仅刷新配置字段（运行中/暂停中的记录不覆盖）。
-- ------------------------------------------------------------------

INSERT INTO ddwx_photo_batch_task
  (aid,name,scope_category_ids,skip_theme_ids,pool_json,grp_limit,model_id,aspect_ratio,resolution,tpl_price,per_theme,status,pid,log_file,total_themes,done_themes,fail_themes,skip_themes,stop_reason,createtime,updatetime)
SELECT 1,'AI证照示例批量生成（证件照模板）','36','',
  '[{"url":"upload/1/photo_batch_pool/pool_model_1.jpg","face":"黑色长发中分披肩、鹅蛋脸、眉目温婉知性的年轻东方女性"},{"url":"upload/1/photo_batch_pool/pool_model_2.jpg","face":"深棕色高马尾、空气刘海、大眼睛、笑容甜美的年轻东方女孩"},{"url":"upload/1/photo_batch_pool/pool_model_3.jpg","face":"黑色长直发中分、鹅蛋脸、明眸白牙笑容甜美、红唇妆容的年轻东方女性"}]',
  99,59,'3:4','2K',9.90,1,0,0,'',0,0,0,0,'',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM ddwx_photo_batch_task t WHERE t.aid=1 AND t.name='AI证照示例批量生成（证件照模板）'
);

-- 已存在时同步关键配置（grp_limit/model/池/范围），运行中(1)/暂停中(2)的任务不动
UPDATE ddwx_photo_batch_task SET
  scope_category_ids='36',
  pool_json='[{"url":"upload/1/photo_batch_pool/pool_model_1.jpg","face":"黑色长发中分披肩、鹅蛋脸、眉目温婉知性的年轻东方女性"},{"url":"upload/1/photo_batch_pool/pool_model_2.jpg","face":"深棕色高马尾、空气刘海、大眼睛、笑容甜美的年轻东方女孩"},{"url":"upload/1/photo_batch_pool/pool_model_3.jpg","face":"黑色长直发中分、鹅蛋脸、明眸白牙笑容甜美、红唇妆容的年轻东方女性"}]',
  grp_limit=99, model_id=59, aspect_ratio='3:4', resolution='2K', updatetime=UNIX_TIMESTAMP()
WHERE aid=1 AND name='AI证照示例批量生成（证件照模板）' AND status NOT IN (1,2);

-- ------------------------------------------------------------------
-- 使用说明：
-- 1) 后台「创作 → 批量生成」列表可见该任务（状态=待启动），点击「启动」即开始
--    为证件照模板逐类生成示例封面；执行器自动识别证照模式（scope 命中证件照分类）。
-- 2) 幂等续跑：cover 已是 upload/1/photo_batch_idphoto/ 下成品的模板自动跳过；
--    如需强制重新生成某模板封面，手动清空该模板 cover 后重启任务。
-- 3) 比例 3:4 为 kie 输出比例，成品用于主题竖版卡片展示，实际裁切规格由模板
--    params_map（spec/size_mm/dpi）在 C 端生成时生效，与封面无关。
-- 4) 回滚（仅撤销本任务记录与明细）：
--    -- DELETE i FROM ddwx_photo_batch_item i JOIN ddwx_photo_batch_task t ON t.id=i.task_id WHERE t.aid=1 AND t.name='AI证照示例批量生成（证件照模板）';
--    -- DELETE FROM ddwx_photo_batch_task WHERE aid=1 AND name='AI证照示例批量生成（证件照模板）';
-- ------------------------------------------------------------------

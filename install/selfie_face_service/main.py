# -*- coding: utf-8 -*-
"""
自拍功能 · 人脸识别 sidecar 微服务（本地部署，零第三方云端 API）
================================================================
职责（与 extend/photo/FaceClient.php 的 HTTP 契约一一对应）：
  GET  /health   探活（设置页「测试连接」）
  POST /analyze  人脸分析：bbox / 置信度 / 性别 / 年龄 / 笑脸分数 / 512 维特征
  POST /embed    单图特征提取（取最大人脸）——FaceClient::embed 内部复用 /analyze
  POST /match    余弦匹配 1:N（probe × candidates → topN 降序）
  POST /scene    中文 CLIP 零样本图文匹配（图像 × 候选文本 → topN 降序；
                 用于后台封面自动匹配创作分类/地域标签）
模型：InsightFace buffalo_l（SCRFD 检测 + ArcFace R50 512 维特征 + genderage）
  · onnxruntime CPU 推理；首次加载模型约 5 秒（systemd 常驻预热）
  · 许可注意：代码 MIT；预训练权重仅限非商用研究用途（商用需购买 InsightFace
    许可或替换 CompreFace 等可商用模型——接口契约不变，仅换实现）。
场景模型：Chinese-CLIP ViT-B/16（torch CPU 懒加载；候选文本向量进程内缓存，
  权重首次调用时自动拉取至同目录 models/，可用 SELFIE_CLIP_ROOT 覆盖）。
安全：
  · 仅监听 127.0.0.1（外网不可达）；可选 X-Face-Secret 密钥头校验
  · 请求图片只在内存处理，不落盘；日志只记维度不记图像
部署：见同目录 README.md（venv + systemd 单元 selfie_face.service）
"""
import base64
import binascii
import hmac
import io
import os

import numpy as np
from fastapi import FastAPI, Header, HTTPException, Request
from pydantic import BaseModel
from typing import List, Optional

# uvicorn workers=1：模型常驻单进程（多 worker 会重复加载模型占用内存）
app = FastAPI(title="selfie-face-service", docs_url=None, redoc_url=None)

MODEL_NAME = os.environ.get("SELFIE_FACE_MODEL", "buffalo_l")
FACE_SECRET = os.environ.get("SELFIE_FACE_SECRET", "")  # 空 = 不校验密钥（仅回环部署时）
BIND_HOST = "127.0.0.1"
BIND_PORT = int(os.environ.get("SELFIE_FACE_PORT", "18630"))

_analyzer = None  # 懒加载：首个请求触发模型加载
_clip = None       # CLIP 懒加载：(model, preprocess) 元组；首个 /scene 请求触发
_clip_texts = {}   # 候选文本向量缓存（md5(text) -> np.float32[512]）


def get_analyzer():
    global _analyzer
    if _analyzer is None:
        from insightface.app import FaceAnalysis
        _analyzer = FaceAnalysis(name=MODEL_NAME, providers=["CPUExecutionProvider"])
        _analyzer.prepare(ctx_id=0, det_size=(640, 640))
    return _analyzer


def get_clip():
    """Chinese-CLIP 懒加载（torch CPU）；不可用时抛异常由 /scene 转 500，PHP 侧 fail-closed 降级"""
    global _clip
    if _clip is None:
        from cn_clip.clip import load_from_name
        root = os.environ.get("SELFIE_CLIP_ROOT", os.path.join(os.path.dirname(os.path.abspath(__file__)), "models"))
        model, preprocess = load_from_name("ViT-B-16", device="cpu", download_root=root, use_modelscope=True)
        model.eval()
        _clip = (model, preprocess)
    return _clip


def check_secret(x_face_secret: Optional[str]):
    # 常量时间比较，避免密钥头时序侧信道（header 先编码以兼容非 ASCII 输入）
    if FACE_SECRET and not hmac.compare_digest((x_face_secret or "").encode("utf-8"), FACE_SECRET.encode("utf-8")):
        raise HTTPException(status_code=401, detail="bad secret")


def decode_image(image_b64: str):
    """base64 → BGR ndarray（JPEG/PNG/WebP）；坏数据直接 400"""
    import cv2
    if not image_b64:
        raise HTTPException(status_code=400, detail="empty image")
    if image_b64.startswith("data:image") and "," in image_b64:
        image_b64 = image_b64.split(",", 1)[1]
    try:
        buf = np.frombuffer(base64.b64decode(image_b64), np.uint8)
    except Exception:
        raise HTTPException(status_code=400, detail="bad base64")
    img = cv2.imdecode(buf, cv2.IMREAD_COLOR)
    if img is None or img.size == 0:
        raise HTTPException(status_code=400, detail="bad image")
    return img


def smile_score(landmark) -> float:
    """笑脸启发式打分 0~1（buffalo_l 无专用表情模型，几何特征近似，阈值可配）
    嘴角间距 / 瞳孔间距 比值：≈1.05 平脸 → ≈1.45 大笑，线性映射后截断。"""
    try:
        # landmark: 5 点 [左眼, 右眼, 鼻尖, 左嘴角, 右嘴角]
        left_eye, right_eye, _, left_mouth, right_mouth = landmark[0], landmark[1], landmark[2], landmark[3], landmark[4]
        eye_w = float(np.linalg.norm(right_eye - left_eye))
        mouth_w = float(np.linalg.norm(right_mouth - left_mouth))
        if eye_w < 1e-6:
            return 0.0
        ratio = mouth_w / eye_w
        s = (ratio - 1.05) / 0.40
        return float(max(0.0, min(1.0, s)))
    except Exception:
        return 0.0


def age_group(age: int) -> str:
    if age <= 12:
        return "child"
    if age <= 17:
        return "teen"
    if age <= 35:
        return "young"
    if age <= 55:
        return "middle"
    return "senior"


def face_payloads(img):
    """一次推理 → 标准化 faces 列表（与 PHP 侧契约对齐）"""
    faces = get_analyzer().get(img)
    out = []
    for f in faces:
        try:
            emb = f.normed_embedding  # 已归一化 512 维
        except Exception:
            continue
        if emb is None or len(emb) != 512:
            continue
        gender = "unknown"
        age = 0
        try:
            # insightface genderage：gender=1 男 / 0 女
            gender = "male" if int(f.gender) == 1 else "female"
            age = int(f.age)
        except Exception:
            pass
        x1, y1, w, h = [round(float(v), 1) for v in f.bbox]
        out.append({
            "bbox": [x1, y1, w, h],
            "score": round(float(f.det_score), 4),
            "gender": gender,
            "age": age,
            "age_group": age_group(age),
            "smile": round(smile_score(f.kps), 4),
            "embedding": [round(float(v), 6) for v in emb],  # JSON 传输（约 25KB/脸）
        })
    return out


class AnalyzeBody(BaseModel):
    image: str


class SceneBody(BaseModel):
    image: str
    candidates: List[dict]
    topn: int = 3


# 探活：GET（curl 冒烟）+ POST（PHP FaceClient::ping 统一 POST 探活）双方法兼容
@app.api_route("/health", methods=["GET", "POST"])
def health():
    return {"status": "ok", "model": MODEL_NAME, "loaded": _analyzer is not None, "clip_loaded": _clip is not None}


@app.post("/analyze")
def analyze(body: AnalyzeBody, x_face_secret: Optional[str] = Header(default=None)):
    check_secret(x_face_secret)
    img = decode_image(body.image)
    faces = face_payloads(img)
    return {"faces": faces}


@app.post("/embed")
def embed(body: AnalyzeBody, x_face_secret: Optional[str] = Header(default=None)):
    check_secret(x_face_secret)
    img = decode_image(body.image)
    faces = face_payloads(img)
    if not faces:
        return {"face": None}
    best = max(faces, key=lambda f: f["bbox"][2] * f["bbox"][3])
    return {"face": best}


def decode_embedding_b64(value):
    """base64 小端 float32 向量（512 维）；坏数据返回 None"""
    if not isinstance(value, str):
        return None
    try:
        raw = base64.b64decode(value, validate=True)
    except (binascii.Error, ValueError, UnicodeEncodeError):
        return None
    if len(raw) != 512 * 4:
        return None
    return np.frombuffer(raw, dtype="<f4")


@app.post("/match")
async def match(request: Request, x_face_secret: Optional[str] = Header(default=None)):
    check_secret(x_face_secret)
    try:
        body = await request.json()
    except (ValueError, TypeError):
        raise HTTPException(status_code=400, detail="bad json")
    if not isinstance(body, dict):
        raise HTTPException(status_code=400, detail="bad body")
    raw_probe = body.get("probe_b64") or body.get("probe")
    raw_candidates = body.get("candidates")
    if not isinstance(raw_candidates, list) or not raw_candidates:
        return {"hits": []}
    # PHP 优先传 base64(float32)，500 候选请求由约 5MB 降至约 1.4MB；
    # 同时兼容旧 JSON 浮点数组。向量解码后一次矩阵化并归一化。
    if body.get("probe_b64"):
        probe = decode_embedding_b64(raw_probe)
        if probe is None:
            return {"hits": []}
    else:
        if not isinstance(raw_probe, list) or len(raw_probe) != 512:
            return {"hits": []}
        try:
            probe = np.asarray(raw_probe, dtype=np.float32)
        except (TypeError, ValueError):
            raise HTTPException(status_code=400, detail="bad embedding")
    ids, embs = [], []
    for c in raw_candidates:
        if not isinstance(c, dict) or "id" not in c:
            continue
        if "emb_b64" in c:
            emb = decode_embedding_b64(c["emb_b64"])
            if emb is None:
                continue
        else:
            emb = c.get("emb")
            if not isinstance(emb, list) or len(emb) != 512:
                continue
        try:
            ids.append(int(c["id"]))
        except (TypeError, ValueError):
            continue
        embs.append(emb)
    if not ids:
        return {"hits": []}
    try:
        mat = np.asarray(embs, dtype=np.float32)
    except (TypeError, ValueError):
        raise HTTPException(status_code=400, detail="bad embedding")
    n = np.linalg.norm(probe)
    if n < 1e-6:
        return {"hits": []}
    norms = np.linalg.norm(mat, axis=1)
    valid = norms >= 1e-6
    if not np.any(valid):
        return {"hits": []}
    mat = mat[valid] / norms[valid, None]
    ids = [i for i, ok in zip(ids, valid) if ok]
    scores = mat.dot(probe / n)  # 归一化后点积 = 余弦相似度
    order = np.argsort(-scores)
    hits = [{"id": ids[i], "score": round(float(scores[i]), 6)} for i in order]
    return {"hits": hits}


def scene_hits(body: SceneBody):
    """CLIP 零样本图文匹配：图像编码一次，候选文本向量进程内缓存（候选集稳定时零重复编码）"""
    import cv2
    import hashlib
    import torch
    from PIL import Image
    from cn_clip.clip import tokenize
    if not isinstance(body.candidates, list) or not body.candidates:
        return {"hits": []}
    img = decode_image(body.image)
    pil = Image.fromarray(cv2.cvtColor(img, cv2.COLOR_BGR2RGB))
    model, preprocess = get_clip()
    # 候选清洗：文本非空、id 为正整数
    items = []
    for c in body.candidates:
        if not isinstance(c, dict):
            continue
        text = str(c.get("text", "")).strip()
        try:
            cid = int(c.get("id", 0))
        except (TypeError, ValueError):
            continue
        if not text or cid <= 0:
            continue
        items.append((cid, text))
    if not items:
        return {"hits": []}
    with torch.no_grad():
        # 图像编码（resize 224，CPU 约 0.1s）
        iemb = model.encode_image(preprocess(pil).unsqueeze(0))
        iemb = (iemb / iemb.norm(dim=-1, keepdim=True))[0].numpy().astype(np.float32)
        # 文本向量补齐缓存：仅编码未缓存过的文本（批量 tokenize 一次前向）
        pending = [(hashlib.md5(t.encode("utf-8")).hexdigest(), t) for _, t in items]
        todo = []
        seen = set()
        for k, t in pending:
            if k not in _clip_texts and k not in seen:
                todo.append((k, t))
                seen.add(k)
        if todo:
            tembs = model.encode_text(tokenize([t for _, t in todo]))
            tembs = tembs / tembs.norm(dim=-1, keepdim=True)
            for (k, t), emb in zip(todo, tembs):
                _clip_texts[k] = emb.numpy().astype(np.float32)
    ids = [cid for cid, _ in items]
    mat = np.stack([_clip_texts[k] for k, _ in pending])
    scores = mat.dot(iemb)
    topn = max(1, min(int(body.topn or 3), len(ids)))
    order = np.argsort(-scores)[:topn]
    return {"hits": [{"id": ids[i], "score": round(float(scores[i]), 4)} for i in order]}


@app.post("/scene")
def scene(body: SceneBody, x_face_secret: Optional[str] = Header(default=None)):
    check_secret(x_face_secret)
    return scene_hits(body)


if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host=BIND_HOST, port=BIND_PORT, workers=1, log_level="info")

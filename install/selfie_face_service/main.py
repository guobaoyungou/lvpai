# -*- coding: utf-8 -*-
"""
自拍功能 · 人脸识别 sidecar 微服务（本地部署，零第三方云端 API）
================================================================
职责（与 extend/photo/FaceClient.php 的 HTTP 契约一一对应）：
  GET  /health   探活（设置页「测试连接」）
  POST /analyze  人脸分析：bbox / 置信度 / 性别 / 年龄 / 笑脸分数 / 512 维特征
  POST /embed    单图特征提取（取最大人脸）——FaceClient::embed 内部复用 /analyze
  POST /match    余弦匹配 1:N（probe × candidates → topN 降序）
模型：InsightFace buffalo_l（SCRFD 检测 + ArcFace R50 512 维特征 + genderage）
  · onnxruntime CPU 推理；首次加载模型约 5 秒（systemd 常驻预热）
  · 许可注意：代码 MIT；预训练权重仅限非商用研究用途（商用需购买 InsightFace
    许可或替换 CompreFace 等可商用模型——接口契约不变，仅换实现）。
安全：
  · 仅监听 127.0.0.1（外网不可达）；可选 X-Face-Secret 密钥头校验
  · 请求图片只在内存处理，不落盘；日志只记维度不记图像
部署：见同目录 README.md（venv + systemd 单元 selfie_face.service）
"""
import base64
import io
import os

import numpy as np
from fastapi import FastAPI, Header, HTTPException
from pydantic import BaseModel
from typing import List, Optional

# uvicorn workers=1：模型常驻单进程（多 worker 会重复加载模型占用内存）
app = FastAPI(title="selfie-face-service", docs_url=None, redoc_url=None)

MODEL_NAME = os.environ.get("SELFIE_FACE_MODEL", "buffalo_l")
FACE_SECRET = os.environ.get("SELFIE_FACE_SECRET", "")  # 空 = 不校验密钥（仅回环部署时）
BIND_HOST = "127.0.0.1"
BIND_PORT = int(os.environ.get("SELFIE_FACE_PORT", "18630"))

_analyzer = None  # 懒加载：首个请求触发模型加载


def get_analyzer():
    global _analyzer
    if _analyzer is None:
        from insightface.app import FaceAnalysis
        _analyzer = FaceAnalysis(name=MODEL_NAME, providers=["CPUExecutionProvider"])
        _analyzer.prepare(ctx_id=0, det_size=(640, 640))
    return _analyzer


def check_secret(x_face_secret: Optional[str]):
    if FACE_SECRET and (x_face_secret or "") != FACE_SECRET:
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


class MatchCandidate(BaseModel):
    id: int
    emb: List[float]


class MatchBody(BaseModel):
    probe: List[float]
    candidates: List[MatchCandidate]


# 探活：GET（curl 冒烟）+ POST（PHP FaceClient::ping 统一 POST 探活）双方法兼容
@app.api_route("/health", methods=["GET", "POST"])
def health():
    return {"status": "ok", "model": MODEL_NAME, "loaded": _analyzer is not None}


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


@app.post("/match")
def match(body: MatchBody, x_face_secret: Optional[str] = Header(default=None)):
    check_secret(x_face_secret)
    if len(body.probe) != 512 or not body.candidates:
        return {"hits": []}
    probe = np.asarray(body.probe, dtype=np.float32)
    n = np.linalg.norm(probe)
    if n < 1e-6:
        return {"hits": []}
    probe = probe / n
    ids, embs = [], []
    for c in body.candidates:
        if len(c.emb) != 512:
            continue
        v = np.asarray(c.emb, dtype=np.float32)
        m = np.linalg.norm(v)
        if m < 1e-6:
            continue
        ids.append(c.id)
        embs.append(v / m)
    if not ids:
        return {"hits": []}
    mat = np.vstack(embs)
    scores = mat.dot(probe)  # 归一化后点积 = 余弦相似度
    order = np.argsort(-scores)
    hits = [{"id": int(ids[i]), "score": round(float(scores[i]), 6)} for i in order]
    return {"hits": hits}


if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host=BIND_HOST, port=BIND_PORT, workers=1, log_level="info")

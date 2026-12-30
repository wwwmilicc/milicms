"""米莉动画数据 v3：只用一个身体（蹲坐图），保证所有状态形象一致。
- 表情：从其他参考图借脸部，配准到蹲坐图坐标，用羽化遮罩融合。
- 动作：挥爪的前爪、笔记本和敲键盘的爪子，从参考图描成独立部件，叠在身体前面动，不切开身体。
- 尾巴：单独描摹，画在身体后面摆动，所以没有切口。
输出同目录的 millie-data.js
"""
import json
from pathlib import Path
import numpy as np
import cv2
import trace_pose as t
import reg

K = t.K
OUT = str(Path(__file__).resolve().parent / "millie-data.js")


def poly_mask(pts):
    m = np.zeros((t.N * K, t.N * K), np.uint8)
    cv2.fillPoly(m, [np.array(pts, np.int32) * K], 1)
    return m.astype(bool)


def rect_mask(x0, y0, x1, y1):
    return poly_mask([(x0, y0), (x1, y0), (x1, y1), (x0, y1)])


_cache = {}


def layers(key, region=None):
    """描摹 key 那张图；region 是 512 坐标下的区域（放大 K 倍后的布尔图），只保留区域内的部分"""
    if key not in _cache:
        f, d = t.POSES[key]
        _cache[key] = t.masks(t.load(f, d))
    big, lum, body, gray, dgray, col, ink = _cache[key]
    R = np.ones_like(body) if region is None else region
    out = {"fill": t.path_d(body & R), "gray": t.path_d(gray & ~dgray & R), "dgray": t.path_d(dgray & R),
           "ink": t.path_d(ink & R), "colors": []}
    if (col & R).any():
        hsv = cv2.cvtColor(np.clip(big, 0, 255).astype(np.uint8), cv2.COLOR_RGB2HSV)
        hue = hsv[..., 0].astype(np.int32)
        for lo, hi in [(0, 12), (12, 25), (25, 40), (40, 95), (95, 135), (135, 181)]:
            m = t.clean(col & R & (hue >= lo) & (hue < hi), K * K * 3)
            if m.sum() >= K * K * 6:
                out["colors"].append([t.hexc(big[m].mean(0)), t.path_d(m)])
    return out


def eyes_of(key):
    big, lum, body, gray, dgray, col, ink = _cache[key]
    n, lab, st, _ = cv2.connectedComponentsWithStats(ink.astype(np.uint8), connectivity=8)
    eyes = []
    for i in range(1, n):
        x, y, w, h, area = st[i]
        w0, h0 = w / K, h / K
        if 6 <= w0 <= 30 and 7 <= h0 <= 34 and area / (w * h) > .55 and .45 < w0 / h0 < 1.6 and y / K < 230 and x / K > 150:
            eyes.append(lab == i)
    eyes.sort(key=lambda c: np.nonzero(c)[1].mean())
    return eyes


def inv_map(M, pts):
    """M: donor->idle 的 2x3；返回 idle 坐标点在 donor 里的位置"""
    A = np.vstack([M, [0, 0, 1]])
    Ai = np.linalg.inv(A)
    return [(Ai @ [x, y, 1])[:2] for x, y in pts]


def mat(M):
    return [round(float(v), 4) for v in (M[0][0], M[1][0], M[0][1], M[1][1], M[0][2], M[1][2])]


I = np.array([[1, 0, 0], [0, 1, 0]], float)
FACE_BOX = [(140, 140), (374, 140), (374, 292), (140, 292)]  # 蹲坐图里脸的范围（遮罩羽化在这里面）

data = {"base": None, "faces": {}, "parts": {}, "fx": {}}

# 1) 身体：蹲坐图，去掉尾巴远端；眼睛单独拆出
TAIL = (392, 372, 446, 470)
base_region = ~rect_mask(*TAIL)
data["base"] = layers("idle", base_region)
eyes = eyes_of("idle")
data["base"]["eyes"] = [t.path_d(e) for e in eyes]
# 腿缝阴影靠右腿的那一小段：只抬左腿时，右腿部件的裁切比洞宽 1.5px，会带出一条灰边，rig 里用这块盖白
_, _, _, gray0, dgray0, _, _ = _cache["idle"]
data["base"]["gap"] = t.path_d(gray0 & ~dgray0 & rect_mask(256, 405, 268, 450))
# 尾巴：从根部（藏在身体后面）到尾尖
data["parts"]["tail"] = {"m": mat(I), "o": [384, 440], **layers("idle", rect_mask(370, 372, 446, 470))}

# 2) 表情：换脸
faces = {"calm": ("calm", None), "eager": ("eager", None), "sorry": ("sorry", None), "angry": ("angry", None),
         "happy": ("happy", (40, 300)), "sleep": ("sleep", (150, 290))}
for name, (key, rng) in faces.items():
    M = I if rng is None else reg.reg(key, *rng)[0]
    pts = inv_map(M, FACE_BOX)
    xs, ys = [p[0] for p in pts], [p[1] for p in pts]
    region = rect_mask(min(xs) - 6, min(ys) - 6, max(xs) + 6, max(ys) + 6)
    L = layers(key, region)
    if key == "eager":  # 说话借嘴用
        L["mouthOnly"] = layers(key, rect_mask(218, 222, 296, 276))
    data["faces"][name] = {"m": mat(M), **L}
    print("face", name, mat(M))

# 3) 动作部件
# 挥爪：打招呼图里的前爪（含爪垫），右侧贴着耳朵的那条线算前爪的轮廓
ARM = [(64, 162), (120, 165), (134, 182), (155, 203), (170, 250), (186, 290), (178, 306), (140, 300), (100, 252), (64, 200)]
ARM_AT = np.array([[1, 0, 22], [0, 1, 18]], float)  # 前爪搬到蹲坐图左肩，下端藏在身体里
data["parts"]["arm"] = {"m": mat(ARM_AT), "o": [176, 322], **layers("wave", poly_mask(ARM))}
# 干活：不再借参考图里的爪子（那只狗身体朝向不同，叠上去线条会乱）。
# 笔记本在 millie-rig.js 里画成道具，米莉用自己的两条前腿在键盘上敲。

# 4) 漂浮物：按区域截取原图里的问号、Zzz、彩纸（保持原图坐标，rig 里再定位）
for key, box in (("wait", (158, 26, 206, 86)), ("sleep", (260, 46, 344, 110))):
    L = layers(key, rect_mask(*box))
    data["fx"][key] = {"ink": L["ink"], "colors": L["colors"]}
big, lum, body, gray, dgray, col, ink = _cache.get("celebrate") or (layers("celebrate") and _cache["celebrate"])
near = cv2.dilate(body.astype(np.uint8), cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (K * 3 | 1,) * 2)).astype(bool)
data["fx"]["celebrate"] = {"ink": "", "colors": layers("celebrate", ~near)["colors"]}

open(OUT, "w", encoding="utf-8").write("window.MILLIE_DATA=" + json.dumps(data, ensure_ascii=False, separators=(",", ":")) + ";")
print("size", len(json.dumps(data)) // 1024, "KB")

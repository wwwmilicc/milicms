"""把米莉的状态参考图描成分层矢量，输出给 millie-rig 用的姿势数据。
用法: python trace_pose.py <out.js> [只描某几个 key...]
每个姿势拆成几层：fill（白色身体）、gray（灰色阴影）、color（彩色：舌头/腮红/彩纸等）、ink（黑线，不含眼睛）、eyes（眼睛，单独做眨眼）、fx（身体外面的漂浮物：问号、Zzz、彩纸）。
"""
import sys
from pathlib import Path
import json
import numpy as np
import cv2
import potrace
from PIL import Image

ROOT = str(Path(__file__).resolve().parents[2] / "docs" / "设计参考") + "/"  # 参考图
POSES = {  # key: (文件, 背景是否深色)
    "idle": ("蹲坐.jpeg", 0), "calm": ("待机.png", 0), "eager": ("摇尾巴.png", 0),
    "work": ("干活敲笔记本.png", 0), "sleep": ("睡着了.png", 0), "sorry": ("出错了耳朵耷拉、冒汗.png", 0),
    "celebrate": ("庆祝打包成功、彩纸.png", 0), "wave": ("打招呼挥爪.png", 0), "happy": ("做完了眯眼笑、蹦一下.png", 0),
    "wait": ("等你点头歪头、问号.png", 0), "angry": ("生气.png", 0),
}  # 开心/趴着/参考 三张是深色底、线条更细，风格不统一，不用
N = 512  # 统一画布
K = 3  # 描摹时放大倍数


def load(name, dark):
    im = Image.open(ROOT + name).convert("RGB").resize((N, N), Image.LANCZOS)
    a = np.asarray(im).astype(np.float32)
    if not dark:
        # 去掉右下角水印（狗的身体不在这个角落）
        a[int(N * .9):, int(N * .74):] = 255
        return a
    # 深色背景：先从四角漫过黑底、光晕和外轮廓，剩下最大的一块是狗的内部；补洞后外扩一圈把轮廓线包回来，其余刷白
    lum = a @ [0.299, 0.587, 0.114]
    free = (lum < 150).astype(np.uint8)
    ff = np.zeros((N + 2, N + 2), np.uint8)
    for s in [(0, 0), (N - 1, 0), (0, N - 1), (N - 1, N - 1)]:
        if free[s[1], s[0]]:
            cv2.floodFill(free, ff, s, 2)
    inside = (free != 2).astype(np.uint8)
    n, lab, st, _ = cv2.connectedComponentsWithStats(inside, connectivity=4)
    keep = (lab == 1 + np.argmax(st[1:, cv2.CC_STAT_AREA])).astype(np.uint8)
    cs, _ = cv2.findContours(keep, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_NONE)
    sil = np.zeros_like(keep); cv2.drawContours(sil, cs, -1, 1, -1)
    sil = cv2.dilate(sil, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (7, 7)))
    a[sil == 0] = 255
    return a


def clean(mask, min_area):
    m = mask.astype(np.uint8)
    for target in (1, 0):
        src = m if target == 1 else 1 - m
        n, lab, st, _ = cv2.connectedComponentsWithStats(src, connectivity=8)
        small = np.isin(lab, [i for i in range(1, n) if st[i, cv2.CC_STAT_AREA] < min_area])
        m[small] = 1 - target
    return m.astype(bool)


def masks(rgb):
    big = cv2.resize(rgb, None, fx=K, fy=K, interpolation=cv2.INTER_CUBIC)
    big = cv2.GaussianBlur(big, (0, 0), K * 0.5)
    r, g, b = big[..., 0], big[..., 1], big[..., 2]
    lum = 0.299 * r + 0.587 * g + 0.114 * b
    sat = big.max(-1) - big.min(-1)
    a1 = K * K * 3
    ink = clean((lum < 105) & (sat < 60), a1)
    col = clean((sat > 38) & ~ink, a1)
    free = (~ink).astype(np.uint8)
    h, w = free.shape
    ff = np.zeros((h + 2, w + 2), np.uint8)
    for s in [(0, 0), (w - 1, 0), (0, h - 1), (w - 1, h - 1)]:
        if free[s[1], s[0]] == 1:
            cv2.floodFill(free, ff, s, 2)
    body = clean(free != 2, K * K * 200)
    halo = cv2.dilate(ink.astype(np.uint8), cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (int(K * 1.6) | 1,) * 2)).astype(bool)
    gray = (lum < 228) & (lum >= 105) & body & ~col & ~halo
    gray = cv2.morphologyEx(gray.astype(np.uint8), cv2.MORPH_OPEN, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (K + 1,) * 2)).astype(bool)
    gray = clean(gray, K * K * 6)
    dgray = gray & (lum < 175)  # 笔记本等深灰
    return big, lum, body, gray, dgray, col, ink


def path_d(mask):
    if not mask.any():
        return ""
    plist = potrace.Bitmap(~mask).trace(turdsize=K * K * 3, alphamax=1.05, opticurve=True, opttolerance=0.5)
    f = lambda v: f"{v / K:.1f}".rstrip("0").rstrip(".")
    out = []
    for c in plist:
        out.append(f"M{f(c.start_point.x)} {f(c.start_point.y)}")
        for s in c.segments:
            if s.is_corner:
                out.append(f"L{f(s.c.x)} {f(s.c.y)}L{f(s.end_point.x)} {f(s.end_point.y)}")
            else:
                out.append(f"C{f(s.c1.x)} {f(s.c1.y)} {f(s.c2.x)} {f(s.c2.y)} {f(s.end_point.x)} {f(s.end_point.y)}")
        out.append("Z")
    return "".join(out)


def hexc(rgb):
    return "#%02X%02X%02X" % tuple(int(max(0, min(255, v))) for v in rgb)


def trace(key):
    name, dark = POSES[key]
    big, lum, body, gray, dgray, col, ink = masks(load(name, dark))
    # 身体附近（外扩一点）以外的黑线和彩色块算漂浮物
    near = cv2.dilate(body.astype(np.uint8), cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (K * 3 | 1,) * 2)).astype(bool)
    # 眼睛：脸部区域里、实心、近圆的黑块
    n, lab, st, cen = cv2.connectedComponentsWithStats(ink.astype(np.uint8), connectivity=8)
    eyes = np.zeros_like(ink)
    eye_list = []
    fx_ink = np.zeros_like(ink)
    for i in range(1, n):
        x, y, w, h, area = st[i]
        comp = lab == i
        if not (comp & near).any():
            fx_ink |= comp
            continue
        w0, h0 = w / K, h / K
        if 6 <= w0 <= 30 and 7 <= h0 <= 34 and area / (w * h) > .55 and .45 < w0 / h0 < 1.6 and y / K < N * .6:
            eyes |= comp
            eye_list.append(comp)
    # 眼睛里的白色高光是孔洞，描摹时会自动保留
    ink_main = ink & ~eyes & ~fx_ink
    # 彩色层按色相聚成几组，各用平均色
    layers = []
    if col.any():
        hsv = cv2.cvtColor(np.clip(big, 0, 255).astype(np.uint8), cv2.COLOR_RGB2HSV)
        hue = hsv[..., 0].astype(np.int32)
        bins = [(0, 12), (12, 25), (25, 40), (40, 95), (95, 135), (135, 181)]
        for lo, hi in bins:
            m = col & (hue >= lo) & (hue < hi)
            m = clean(m, K * K * 3)
            if m.sum() < K * K * 6:
                continue
            c = hexc(big[m].mean(0))
            layers.append(("color", c, m & near))
            layers.append(("fxcolor", c, m & ~near))
    out = {"fill": path_d(body), "gray": path_d(gray & ~dgray), "dgray": path_d(dgray),
           "ink": path_d(ink_main), "eyes": [path_d(e) for e in sorted(eye_list, key=lambda c: np.nonzero(c)[1].mean())], "fxink": path_d(fx_ink),
           "colors": [[c, path_d(m)] for kind, c, m in layers if kind == "color" and m.any()],
           "fxcolors": [[c, path_d(m)] for kind, c, m in layers if kind == "fxcolor" and m.any()]}
    ys, xs = np.nonzero(body)
    out["box"] = [round(xs.min() / K), round(ys.min() / K), round(xs.max() / K), round(ys.max() / K)]
    # 眼睛位置，给眨眼和看鼠标用
    ey, ex = np.nonzero(eyes)
    out["eyeBox"] = [round(ex.min() / K), round(ey.min() / K), round(ex.max() / K), round(ey.max() / K)] if ex.size else None
    return out


if __name__ == "__main__":
    OUT = sys.argv[1]
    keys = sys.argv[2:] or list(POSES)
    data = {}
    for k in keys:
        data[k] = trace(k)
        sz = len(json.dumps(data[k]))
        print(k, data[k]["box"], data[k]["eyeBox"], f"{sz // 1024}KB")
    open(OUT, "w", encoding="utf-8").write("window.MILLIE_POSES=" + json.dumps(data, ensure_ascii=False, separators=(",", ":")) + ";")

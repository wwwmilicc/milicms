"""把米莉 GIF 逐帧描摹成分层矢量 SVG（SMIL 逐帧播放，时长与原 GIF 完全一致）。
用法: python trace_gif.py <in.gif> <out.svg> [scale] [opttolerance]
opttolerance 越大节点越少、文件越小，曲线会略偏离原图。
"""
import sys
import numpy as np
import cv2
import potrace
from PIL import Image

SRC, OUT = sys.argv[1], sys.argv[2]
K = int(sys.argv[3]) if len(sys.argv) > 3 else 3  # 放大倍数，越大曲线越顺、节点越多
TOL = float(sys.argv[4]) if len(sys.argv) > 4 else 1.5
Q = 1  # 坐标量化到 1/Q 像素；1 = 整像素，官网 300px 左右显示看不出；要更精细改 2（文件约大 15%）

# 图层：名称、颜色。从下到上绘制。
LAYERS = [("body", "#FFFFFF"), ("gray", "#C4C3C6"), ("pink", "#E58C98"), ("ink", "#0A0A0A")]
# 不要 shade 层：原图里那一圈浅灰几乎全是 GIF 抗锯齿/压缩杂质


def frames(path):
    im = Image.open(path)
    for i in range(im.n_frames):
        im.seek(i)
        rgba = im.convert("RGBA")
        bg = Image.new("RGBA", rgba.size, (251, 251, 251, 255))
        bg.alpha_composite(rgba)
        yield np.asarray(bg.convert("RGB")).astype(np.float32), im.info.get("duration", 100)


def clean(mask, min_area):
    """去掉面积小于 min_area 的碎块（压缩噪点），并补上小于 min_area 的孔洞"""
    m = mask.astype(np.uint8)
    for target in (1, 0):
        src = m if target == 1 else 1 - m
        n, lab, st, _ = cv2.connectedComponentsWithStats(src, connectivity=8)
        small = np.isin(lab, [i for i in range(1, n) if st[i, cv2.CC_STAT_AREA] < min_area])
        m[small] = 1 - target
    return m.astype(bool)


def masks(rgb):
    big = cv2.resize(rgb, None, fx=K, fy=K, interpolation=cv2.INTER_CUBIC)
    big = cv2.GaussianBlur(big, (0, 0), K * 0.7)  # 先柔化再取阈值：边缘顺滑，压缩块噪点消失
    r, g, b = big[..., 0], big[..., 1], big[..., 2]
    lum = 0.299 * r + 0.587 * g + 0.114 * b
    sat = big.max(-1) - big.min(-1)
    a1 = K * K * 4  # 原图 4 像素以下的东西都算杂质
    ink = clean(lum < 126, a1)
    pink = clean((sat > 30) & (r > g + 25) & ~ink, a1)
    free = (~ink).astype(np.uint8)
    h, w = free.shape
    ff = np.zeros((h + 2, w + 2), np.uint8)
    for seed in [(0, 0), (w - 1, 0), (0, h - 1), (w - 1, h - 1)]:
        if free[seed[1], seed[0]] == 1:
            cv2.floodFill(free, ff, seed, 2)
    body = free != 2
    # 灰色：取白(251)与灰(~196)的中点做阈值；黑线外扩一圈再排除，去掉黑线边缘的灰色光晕
    halo = cv2.dilate(ink.astype(np.uint8), cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (int(K * 2.2) | 1,) * 2)).astype(bool)
    gray = (lum < 224) & body & ~ink & ~pink & ~halo
    gray = cv2.morphologyEx(gray.astype(np.uint8), cv2.MORPH_OPEN, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (K + 1,) * 2)).astype(bool)
    gray = clean(gray, K * K * 8)
    return {"body": body, "gray": gray, "pink": pink, "ink": ink}


def path_d(mask):
    if not mask.any():
        return ""
    bm = potrace.Bitmap(~mask)  # potracer 描的是 False 区域，所以取反
    plist = bm.trace(turdsize=K * K * 4, alphamax=1.3, opticurve=True, opttolerance=TOL)
    q = lambda p: (round(p.x * Q / K), round(p.y * Q / K))
    # 相对坐标 + 整数，同一命令连续出现只写一次字母（SVG 允许隐式重复）
    out, st = [], {"cur": (0, 0), "last": ""}

    def emit(cmd, pts):
        # 所有点都相对本段起点；负号本身就能分隔数字
        cx, cy = st["cur"]
        nums = [v for x, y in pts for v in (x - cx, y - cy)]
        body = "".join(("" if i == 0 or n < 0 else " ") + str(n) for i, n in enumerate(nums))
        out.append((cmd if cmd != st["last"] else ("" if nums[0] < 0 else " ")) + body)
        st["cur"], st["last"] = pts[-1], cmd

    for curve in plist:
        start = q(curve.start_point)
        emit("m", [start])
        for seg in curve.segments:
            if seg.is_corner:
                emit("l", [q(seg.c)])
                emit("l", [q(seg.end_point)])
            else:
                emit("c", [q(seg.c1), q(seg.c2), q(seg.end_point)])
        out.append("z")
        st["cur"], st["last"] = start, "z"
    return "".join(out)


fr = []
for rgb, dur in frames(SRC):
    # 和上一帧几乎一样（变动不到 50 个像素）就并进上一帧、延长时长，总时长不变
    if fr and (np.abs(rgb - fr[-1][0]).max(-1) > 40).sum() < 50:
        fr[-1] = (fr[-1][0], fr[-1][1] + dur)
    else:
        fr.append((rgb, dur))
total = sum(d for _, d in fr)
W = fr[0][0].shape[1]
H = fr[0][0].shape[0]
parts = [f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W * Q} {H * Q}" role="img" aria-label="米莉">',
         f"<!-- 由 {SRC.split('/')[-1]} 逐帧描摹，{len(fr)} 帧，总时长 {total}ms，与原 GIF 一致 -->"]
t = 0
for i, (rgb, dur) in enumerate(fr):
    m = masks(rgb)
    a, b = t / total, (t + dur) / total
    t += dur
    # discrete：只在本帧时间窗内显示
    if i == 0:
        vals, kt = "inline;none", f"0;{b:.5f}"
    else:
        vals, kt = "none;inline;none", f"0;{a:.5f};{b:.5f}"
    g = [f'<g display="{"inline" if i == 0 else "none"}"><animate attributeName="display" values="{vals}" keyTimes="{kt}" dur="{total}ms" calcMode="discrete" repeatCount="indefinite"/>']
    for name, col in LAYERS:
        d = path_d(m[name])
        if d:
            g.append(f'<path fill="{col}" fill-rule="evenodd" d="{d}"/>' if name != "body" else f'<path fill="{col}" d="{d}"/>')
    g.append("</g>")
    parts.append("".join(g))
    print(f"frame {i + 1}/{len(fr)}", end="\r")
parts.append("</svg>")
open(OUT, "w", encoding="utf-8").write("\n".join(parts))
print(f"\n{OUT}: {len(fr)} frames, {total}ms")

"""
FG Adminer logo generator.

Style of the FG extension series: dark navy gradient tile (#081D32 -> #113758,
corner radius 95 on 512), soft "clay" shapes in cream and coral (#FF6B4A family),
content centred, drop shadows that follow the outline of each element.

Variants (python3 make_logo_fgadminer.py [lock|plain|key|all]) - "lock" is the chosen logo and
writes logo.svg/.png/.webp; the others write logo_plain.* and logo_key.*:
  plain  - three database slabs (cream / coral / cream) with status dots
  lock   - cream database stack (centred, as in plain) + small coral padlock badge (Super User only access)
  key    - cream database stack + coral key across it

Output goes next to this script.
Needs Pillow and Playwright (Chromium).
"""
import math
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
NAVY_DOT = "#0A2238"


# --- shared definitions ----------------------------------------------------------
DEFS = """
  <defs>
    <linearGradient id="tile" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="#081D32"/><stop offset="1" stop-color="#113758"/>
    </linearGradient>
    <clipPath id="tileClip"><rect width="512" height="512" rx="95" ry="95"/></clipPath>

    <linearGradient id="creamBody" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0" stop-color="#F6F2EC"/><stop offset=".45" stop-color="#E4DFD8"/>
      <stop offset="1" stop-color="#C4BFB8"/>
    </linearGradient>
    <linearGradient id="creamTop" x1="0.1" y1="0" x2="0.9" y2="1">
      <stop offset="0" stop-color="#FFFFFF"/><stop offset="1" stop-color="#E6E1DA"/>
    </linearGradient>
    <linearGradient id="coralBody" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0" stop-color="#FF8466"/><stop offset=".45" stop-color="#EE5C3E"/>
      <stop offset="1" stop-color="#C8452B"/>
    </linearGradient>
    <linearGradient id="coralTop" x1="0.1" y1="0" x2="0.9" y2="1">
      <stop offset="0" stop-color="#FF9B80"/><stop offset="1" stop-color="#EC5A3C"/>
    </linearGradient>
    <linearGradient id="coralFace" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#FF8A6B"/><stop offset=".5" stop-color="#F0603F"/>
      <stop offset="1" stop-color="#CC472C"/>
    </linearGradient>
    <linearGradient id="bodyShade" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="#000" stop-opacity="0.10"/>
      <stop offset=".5" stop-color="#000" stop-opacity="0"/>
      <stop offset="1" stop-color="#000" stop-opacity="0.16"/>
    </linearGradient>
    <linearGradient id="rim" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0" stop-color="#fff" stop-opacity="0.28"/>
      <stop offset=".12" stop-color="#fff" stop-opacity="0"/>
      <stop offset=".9" stop-color="#000" stop-opacity="0"/>
      <stop offset="1" stop-color="#000" stop-opacity="0.12"/>
    </linearGradient>
    <linearGradient id="coralDot" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#FF8A6B"/><stop offset="1" stop-color="#D84A2D"/>
    </linearGradient>
    <linearGradient id="creamDot" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#FFFFFF"/><stop offset="1" stop-color="#D9D4CC"/>
    </linearGradient>

    <!-- shadows follow the outline of the element they are applied to -->
    <filter id="shadow" x="-20%" y="-20%" width="140%" height="160%">
      <feDropShadow dx="0" dy="7" stdDeviation="6" flood-color="#020C18" flood-opacity="0.55"/>
    </filter>
    <filter id="shadowFront" x="-30%" y="-30%" width="160%" height="170%">
      <feDropShadow dx="0" dy="8" stdDeviation="6.5" flood-color="#020C18" flood-opacity="0.65"/>
    </filter>
    <filter id="dotShadow" x="-100%" y="-100%" width="300%" height="300%">
      <feDropShadow dx="0" dy="1.5" stdDeviation="1.4" flood-color="#000" flood-opacity="0.35"/>
    </filter>
    <!-- fine clay speckle, only inside the shape -->
    <filter id="speckle" x="0" y="0" width="100%" height="100%">
      <feTurbulence type="fractalNoise" baseFrequency="1.1" numOctaves="2" seed="7" result="n"/>
      <feColorMatrix in="n" type="matrix"
        values="0 0 0 0 0.35  0 0 0 0 0.25  0 0 0 0 0.22  0 0 0 7 -4.9" result="s"/>
      <feComposite in="s" in2="SourceGraphic" operator="in"/>
    </filter>
  </defs>
"""


def slab(cx, y0, rx, ry, h, step, i, kind, uid):
    """One slab of a stack. i = 0 is the top slab. kind = 'cream' | 'coral'."""
    y = y0 + i * step
    l, r = cx - rx, cx + rx
    body = f"M{l},{y} L{l},{y + h} A{rx},{ry} 0 0 0 {r},{y + h} L{r},{y} Z"
    top = f"M{l},{y} A{rx},{ry} 0 0 1 {r},{y} A{rx},{ry} 0 0 1 {l},{y} Z"
    dot_dx = -0.667 * rx
    dot_y = y + ry * math.sqrt(1 - (dot_dx / rx) ** 2) + h / 2
    dot_fill = "url(#coralDot)" if kind == "cream" else "url(#creamDot)"
    hl = 0.55 if kind == "cream" else 0.35
    return f"""
  <g filter="url(#shadow)">
    <path d="{body}" fill="url(#{kind}Body)"/>
    <path d="{body}" fill="url(#bodyShade)"/>
    <path d="{body}" fill="url(#rim)"/>
    <path d="{body}" filter="url(#speckle)" opacity="0.22"/>
    <path d="{top}" fill="url(#{kind}Top)"/>
    <path d="{top}" fill="none" stroke="#fff" stroke-opacity="{hl}" stroke-width="2.2" clip-path="url(#clip{uid})"/>
    <g filter="url(#dotShadow)"><circle cx="{cx + dot_dx}" cy="{dot_y}" r="{rx * 0.06:.1f}" fill="{dot_fill}"/></g>
  </g>
  <clipPath id="clip{uid}"><rect x="0" y="0" width="512" height="{y}"/></clipPath>"""


def stack(cx, y0, rx, ry, h, step, kinds):
    n = len(kinds)
    out = ""
    for i in range(n - 1, -1, -1):          # bottom slab first
        out += slab(cx, y0, rx, ry, h, step, i, kinds[i], f"s{i}")
    return out


def content_plain():
    rx, ry, h, step = 116, 34, 52, 70
    total = 2 * ry + 2 * step + h
    y0 = 256 - total / 2 + ry
    return stack(256, y0, rx, ry, h, step, ["cream", "coral", "cream"])


def padlock(cx, cy):
    """Clay padlock, body centre (cx, cy)."""
    w, h = 118, 98
    x, y = cx - w / 2, cy - h / 2
    sw = 21
    sr = 28                                      # shackle radius
    sx_l, sx_r = cx - sr, cx + sr
    sy_top = y - 2                                # shackle legs end inside the body
    sy_arc = y - 26
    shackle = f"M{sx_l},{sy_top} V{sy_arc} A{sr},{sr} 0 0 1 {sx_r},{sy_arc} V{sy_top}"
    body = f"M{x + 26},{y} H{x + w - 26} A26,26 0 0 1 {x + w},{y + 26} V{y + h - 26} A26,26 0 0 1 {x + w - 26},{y + h} H{x + 26} A26,26 0 0 1 {x},{y + h - 26} V{y + 26} A26,26 0 0 1 {x + 26},{y} Z"
    ky = cy - 8
    key_hole = (f"M{cx},{ky - 12} a12,12 0 1 1 0,24 a12,12 0 1 1 0,-24 Z "
                f"M{cx - 5},{ky + 8} H{cx + 5} L{cx + 7},{ky + 34} H{cx - 7} Z")
    return f"""
  <g filter="url(#shadowFront)">
    <path d="{shackle}" fill="none" stroke="url(#creamBody)" stroke-width="{sw}" stroke-linecap="round" stroke-linejoin="round"/>
    <path d="{shackle}" fill="none" stroke="#fff" stroke-opacity=".35" stroke-width="3" stroke-linecap="round"
          transform="translate(-4,-3)" clip-path="url(#shackleClip)"/>
    <path d="{body}" fill="url(#coralFace)"/>
    <path d="{body}" fill="url(#bodyShade)"/>
    <path d="{body}" fill="url(#rim)"/>
    <path d="{body}" filter="url(#speckle)" opacity="0.22"/>
    <path d="{body}" fill="none" stroke="#fff" stroke-opacity=".30" stroke-width="2.2" clip-path="url(#bodyTopClip)"/>
    <path d="{key_hole}" fill="#fff" fill-opacity=".30" transform="translate(0,2)"/>
    <path d="{key_hole}" fill="{NAVY_DOT}"/>
  </g>
  <clipPath id="shackleClip"><rect x="0" y="0" width="512" height="{y - 2}"/></clipPath>
  <clipPath id="bodyTopClip"><rect x="0" y="0" width="512" height="{y + 14}"/></clipPath>"""


def key_shape(cx, cy, angle):
    """Clay key; bow centre (cx, cy), shaft pointing along `angle` degrees."""
    bow_o, bow_i = 44, 17
    shaft_len, shaft_h = 150, 30
    bow = (f"M{-bow_o},0 a{bow_o},{bow_o} 0 1 0 {2 * bow_o},0 a{bow_o},{bow_o} 0 1 0 {-2 * bow_o},0 Z "
           f"M{-bow_i},0 a{bow_i},{bow_i} 0 1 1 {2 * bow_i},0 a{bow_i},{bow_i} 0 1 1 {-2 * bow_i},0 Z")
    shaft = f"M{bow_o - 8},{-shaft_h / 2} H{bow_o + shaft_len - 12} a12,12 0 0 1 12,12 a12,12 0 0 1 -12,12 H{bow_o - 8} Z"
    tooth1 = f"M{bow_o + shaft_len - 66},{shaft_h / 2 - 2} h19 v30 a6,6 0 0 1 -6,6 h-4 a6,6 0 0 1 -6,-6 Z"
    tooth2 = f"M{bow_o + shaft_len - 36},{shaft_h / 2 - 2} h19 v22 a6,6 0 0 1 -6,6 h-4 a6,6 0 0 1 -6,-6 Z"
    return f"""
  <g filter="url(#shadowFront)" transform="translate({cx},{cy}) rotate({angle}) scale(1,-1)">
    <g fill="url(#coralFace)" fill-rule="evenodd">
      <path d="{shaft}"/><path d="{tooth1}"/><path d="{tooth2}"/><path d="{bow}"/>
    </g>
    <path d="{bow}" fill-rule="evenodd" fill="url(#bodyShade)"/>
    <path d="{shaft}" fill="url(#bodyShade)"/>
    <path d="{bow}" fill-rule="evenodd" filter="url(#speckle)" opacity="0.22"/>
    <path d="{shaft}" filter="url(#speckle)" opacity="0.22"/>
    <circle r="{bow_o - 3}" fill="none" stroke="#fff" stroke-opacity=".28" stroke-width="2.2"
            stroke-dasharray="60 400" stroke-dashoffset="-95"/>
  </g>"""


def content_lock():
    # Same stack, size and (centred) position as the plain variant; the
    # padlock is a smaller badge over its bottom-right corner.
    rx, ry, h, step = 116, 34, 52, 70
    total = 2 * ry + 2 * step + h
    y0 = 256 - total / 2 + ry
    s = stack(256, y0, rx, ry, h, step, ["cream", "cream", "cream"])
    lx, ly, scale = 378, 372, 0.72
    return s + f'<g transform="translate({lx},{ly}) scale({scale}) translate({-lx},{-ly})">' + padlock(lx, ly) + "</g>"


def content_key():
    s = stack(232, 150, 100, 29, 44, 60, ["cream", "cream", "cream"])
    return s + key_shape(362, 358, 225)


VARIANTS = {"plain": content_plain, "lock": content_lock, "key": content_key}


def build_svg(variant, dx=0.0, dy=0.0):
    return f"""<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512">
{DEFS}
  <g clip-path="url(#tileClip)"><rect width="512" height="512" fill="url(#tile)"/></g>
  <g id="content" transform="translate({dx:.1f},{dy:.1f})">{VARIANTS[variant]()}
  </g>
</svg>
"""


def render(variant, page):
    from PIL import Image

    suffix = "" if variant == "lock" else f"_{variant}"
    # pass 1: measure the content so that it can be centred on the tile
    page.set_content(f"<html><body style='margin:0'>{build_svg(variant)}</body></html>")
    bb = page.evaluate("(() => {const b = document.getElementById('content').getBBox(); return [b.x, b.y, b.width, b.height];})()")
    # plain and lock are laid out around the tile centre; only key is auto-centred
    dx = 256 - (bb[0] + bb[2] / 2) if variant == "key" else 0.0
    dy = 256 - (bb[1] + bb[3] / 2) if variant == "key" else 0.0
    svg = build_svg(variant, dx, dy)
    (HERE / f"logo{suffix}.svg").write_text(svg, encoding="utf-8")

    page.set_content(f"<html><body style='margin:0;background:transparent'>{svg}</body></html>")
    png = HERE / f"logo{suffix}.png"
    page.screenshot(path=str(png), omit_background=True, clip={"x": 0, "y": 0, "width": 512, "height": 512})
    Image.open(png).convert("RGBA").save(HERE / f"logo{suffix}.webp", "WEBP", quality=92, method=6)
    print("written", png.name, "(content shifted by %.1f, %.1f)" % (dx, dy))


def main():
    arg = sys.argv[1] if len(sys.argv) > 1 else "lock"
    names = list(VARIANTS) if arg == "all" else [arg]
    from playwright.sync_api import sync_playwright

    with sync_playwright() as p:
        browser = p.chromium.launch()
        page = browser.new_page(viewport={"width": 512, "height": 512}, device_scale_factor=1)
        for n in names:
            render(n, page)
        browser.close()


if __name__ == "__main__":
    main()

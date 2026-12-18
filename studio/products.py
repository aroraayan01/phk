"""The range. blender -b -P products.py -- <outdir> <w> <h> <samples> <name:leather,...>"""
import sys, os, math; sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from kit import *
RED = '#d3134a'

def mats(key, stamp=None, **k):
    c, e, th = LEATHERS[key]
    return leather(c, e, name='main', **k), (leather(c, e, name='stamped', stamp=stamp, **k) if stamp else None), plain('thread', th, .7)
def lining(): return leather(RED, '#6d0a28', grain=1.4, rough=.5, name='lining', mottled=.07)
def S(cx, cy, size): return ('stamp.png', cx, cy, size*.8, size)

def upright(y0=0, lift=0, taper=0, h=1, bow=0, w=1):
    """Flat panel stood up, facing the camera."""
    def f(x, y, z):
        x, y, z = map(np.asarray, (x, y, z)); t = (y/h+.5)
        return x*(1+taper*(t-.5)), y0-z-bow*(1-(2*x/w)**2)*np.clip(t, 0, 1)**2, y+h/2+lift
    return f
def book(path):
    g = rail(path)
    def f(x, y, z):
        a, b, c = g(x, y, z); return a, c, b
    f.length = g.length; return f
def flat_strap(path, y0=0, lean=0):
    """Strap curving in the plane that faces the camera."""
    p = np.array(path, float); cum = np.r_[0, np.cumsum(np.hypot(*np.diff(p, axis=0).T))]
    t = np.gradient(p, cum, axis=0); t /= np.linalg.norm(t, axis=1)[:, None]
    def f(x, y, z):
        s = np.asarray(x, float)+cum[-1]/2; a, b = np.interp(s, cum, p[:, 0]), np.interp(s, cum, p[:, 1])
        ta, tb = np.interp(s, cum, t[:, 0]), np.interp(s, cum, t[:, 1]); s2 = np.clip(s, 0, cum[-1])-s
        zz = b+y*ta-s2*tb
        return a-y*tb-s2*ta, y0-z+lean*zz, zz
    f.length = cum[-1]; return f
def arc(cx, cy, r, a0, a1, n=40): return [(cx+r*math.cos(math.radians(a)), cy+r*math.sin(math.radians(a))) for a in np.linspace(a0, a1, n)]
def edge_stitch(name, w, h, r, z, mat, deform, at=(0, 0, 0), inset=.32, gap=.43, **k):
    return stitch(name, ring_path(w-2*inset, h-2*inset, r-inset, gap), z, mat, deform, at, **k)

def standing_book(key, side, tall, spine, opening, stampsize, inner):
    half = math.radians(opening/2); R = spine/(math.pi-2*half)
    # V seen from its spine side: front cover faces the camera
    turn = math.pi-2*half; pts = [(-side, 0), (0, 0)]+[(R*math.sin(a), R*(1-math.cos(a))) for a in np.linspace(0, turn, 30)[1:]]
    e = pts[-1]; pts += [(e[0]+side*math.cos(turn), e[1]+side*math.sin(turn))]
    dense = []
    for a, b in zip(pts, pts[1:]): dense += [tuple(np.array(a)+(np.array(b)-np.array(a))*t) for t in np.linspace(0, 1, 12, endpoint=False)]
    D0 = book(dense+[pts[-1]]); L = D0.length; D = lambda x, y, z: (lambda a, b, c: (a, b, c+tall/2))(*D0(x, y, z))
    m, st, th = mats(key, S(-L/2+side*.5, 0, stampsize)); lin_ = lining()
    # outside of the cover is -z, so stamp the underside: its uv is shifted by 7.3
    st = mats(key, S(-L/2+side*.5+7.3, 7.3, stampsize))[1]
    o = [panel('cover', L, tall, .8, .2, st, D, groove=.32), edge_stitch('s', L, tall, .8, -.1, th, D),
         panel('lin', L-.8, tall-.8, .5, .1, lin_, D, at=(0, 0, .13), groove=0)]
    inner(o, D, L, lin_); return group('g', o)

def batua(key):
    def inner(o, D, L, li):
        for s in (-1, 1):
            for k, dd in enumerate((9.6, 8.2)):
                o.append(panel(f'p{s}{k}', dd, 8.4, .5, .14, li, D, at=(s*(L/2-.4-dd/2), 0, .27+.17*k), groove=.26))
            o.append(panel(f'c{s}', 5.4, 8, .3, .08, plain(f'c{s}', '#ffc81f' if s > 0 else '#ffffff', .35), D, at=(s*(L/2-.4-8.2-.2), 0, .36), groove=0, rimmed=0))
        o.append(panel('note', 14, 7.4, .05, .03, plain('note', '#9fd0a8', .8), D, at=(0, 1.5, .2), groove=0, rimmed=0))
    g = standing_book(key, 11, 9.4, 1.3, 46, 3.0, inner); g.rotation_euler[2] = math.radians(-20); g.location = (3.6, 0, 0)
    return 13, (0, 12, 66, (-.6, 2, 4.7), 92)

def safar(key):
    def inner(o, D, L, li):
        for s in (-1, 1): o.append(panel(f'p{s}', 5, 13.6, .5, .14, li, D, at=(s*(L/2-2.9), 0, .27), groove=.26))
        navy = plain('navy', '#1c2b57', .6); pg = plain('pages', '#f3efe2', .8)
        o.append(panel('pass', 8.9, 12.6, .35, .1, navy, D, at=(-L/2+5.3, 1.35, .45), groove=0, rimmed=0))
        o.append(panel('pages', 8.6, 12.3, .3, .35, pg, D, at=(-L/2+5.3, 1.35, .7), groove=0, rimmed=0))
        o.append(panel('ticket', 7.2, 15, .2, .03, plain('tk', '#8fd0f2', .6), D, at=(-L/2+5.6, 2.6, .34), groove=0, rimmed=0))
    g = standing_book(key, 10, 14.4, 1.2, 34, 3.6, inner); g.rotation_euler[2] = math.radians(-22); g.location = (3.6, 0, 0)
    return 16, (0, 11, 78, (-.6, 2, 7.9), 88)

def patti(key):
    w, h = 10.4, 7.6; m, st, th = mats(key, S(2.9, -1.0, 2.3)); o = []; D = lambda y0, hh: upright(y0, 0, 0, hh)
    o += [panel('back', w, h, .9, .2, m, D(.62, h)), edge_stitch('sb', w, h, .9, .1, th, D(.62, h))]
    for k, (hh, cc, dx, up, rot) in enumerate(((6.9, '#ffc81f', .2, 3.0, 0), (5.7, '#ffffff', -.25, 2.5, 0), (4.5, RED, .15, 2.1, 0))):
        y = .38-k*.34
        o.append(panel(f'card{k}', 8.56, 5.4, .32, .08, plain(f'card{k}', cc, .35), upright(y, hh-5.4+up-1.2, 0, 5.4), at=(dx, 0, 0), groove=0, rimmed=0))
        o.append(panel(f'pk{k}', w, hh, .9, .18, st if k == 2 else m, D(y-.18, hh), corner=(lambda x, y: np.where(y > 0, .12, .9))))
        o.append(edge_stitch(f's{k}', w, hh, .9, .09, th, D(y-.18, hh)))
    group('g', o, (0, 0, .02), (-9, 0, -20)); return 12, (0, 10, 60, (0, .4, 4.5), 98)

def peti(key):
    m, st, th = mats(key, None); W = 3.6; pts = []; turns = 3.4; N = 420
    for i in range(N+1):
        t = i/N; a = -2*math.pi*turns*t; r = 2.7+t*2.9; pts.append((r*math.cos(a), r*math.sin(a)))
    e, d = np.array(pts[-1]), np.array(pts[-1])-np.array(pts[-2]); d /= np.linalg.norm(d); nrm = np.array([-d[1], d[0]])
    for s in np.linspace(.1, 9.5, 40): pts.append(tuple(e+d*s+nrm*(.012*s*s)))
    g = rail(pts); L = g.length; D = lambda x, y, z: (lambda a, b, c: (a, c, b+W/2))(*g(x, y, z))
    st = mats(key, ('stamp.png', L/2-10.5, 0, -1.6, 2.0))[1]
    o = [panel('belt', L, W, .5, .32, st, D, groove=.34, step=.4), edge_stitch('s', L, W, .5, .16, th, D, inset=.34)]
    end = np.array(pts[-1]); t = np.array(pts[-1])-np.array(pts[-3]); t /= np.linalg.norm(t); brass = BRASS()
    def P(s, z, out=0): q = end+t*s; n = np.array([-t[1], t[0]]); return (q[0]+n[0]*out, q[1]+n[1]*out, z)
    fr = [P(1.5*x/2.2+1.2, W/2+y) for x, y in ring_path(4.4, W+1.5, .7, .12)]
    o.append(tube('buckle', fr, .26, brass, True)); o.append(tube('prong', [P(-.3, W/2, .3), P(1.2, W/2, .42), P(2.9, W/2, .34)], .16, brass))
    lp = [P(-2.6+x*.22, W/2+y, 0) for x, y in ()]
    k = panel('keeper', .9, W+.5, .1, .16, m, lambda x, y, z: tuple(np.asarray(v) for v in (end[0]+t[0]*(x-2.6)-t[1]*(z+.34), end[1]+t[1]*(x-2.6)+t[0]*(z+.34), y+W/2)), groove=0); o.append(k)
    group('g', o, (3.2, 1.5, .05), (0, 0, 44)); return 16, (0, 27, 96, (.2, 0, 1.5), 100)

def chaabi(key):
    m, st, th = mats(key, S(-2.4, 0, 1.9)); W = 2.9; br = BRASS(); sl = STEEL()
    top = [(-5, .55)]+[(x, .55) for x in np.linspace(-4.8, 3.4, 40)]+[(4+.55*math.sin(a), .55*math.cos(a)) for a in np.linspace(0, math.pi, 24)]+[(x, -.55) for x in np.linspace(3.4, -5, 40)]
    top = [(x, .34+.0+(y*(.45+.55*max(0, min(1, (x+3)/6))))) for x, y in top]
    g = rail(top); L = g.length; D = lambda x, y, z: (lambda a, b, c: (a, b, c+.35))(*g(x, y, z)); s0 = lambda x: x+5-L/2
    st = mats(key, S(s0(-2.3), 0, 2.0))[1]
    o = [panel('strap', L, W, .7, .2, st, D, groove=.3, step=.25), edge_stitch('s', L, W, .7, .1, th, D, inset=.3)]
    o.append(dome('rivet', (1.7, 0, 1.05), .42, .2, br, (0, 0, 1)))
    ring = [(5.9+2.1*math.cos(a), 2.1*math.sin(a), .66+.42*math.cos(a)*-1*.5) for a in np.linspace(0, 2*math.pi, 90, endpoint=False)]
    o.append(tube('ring', ring, .15, sl, True)); ring2 = [(x, y, z+.27) for x, y, z in ring]; o.append(tube('ring2', ring2, .15, sl, True))
    def key_(nm, col, loc, rot, red=False):
        q = []; mat = col
        q.append(panel(nm+'h', 2.5, 2.5, 1.2, .24, mat, groove=0, rimmed=0)); q.append(panel(nm+'b', 4.6, .85, .12, .2, mat, at=(3.3, 0, 0), groove=0, rimmed=0))
        for i, d in enumerate((.35, .55, .25, .5, .4)): q.append(panel(f'{nm}t{i}', .5, d, .05, .2, mat, at=(2.6+i*.62, -.42-d/2+.06, 0), groove=0, rimmed=0))
        return group(nm, q, loc, rot)
    k1 = key_('k1', br, (8.6, .7, .45), (0, 4, 18)); k2 = key_('k2', sl, (8.2, -1.2, .8), (0, 6, -38))
    group('g', o+[k1, k2], (-1.6, 0, 0), (0, 0, 0)).rotation_euler[2] = math.radians(48)
    return 12, (0, 50, 70, (.9, 1.4, .3), 100)

def gusset(w, h, r, depth, mat, y0=0, taper=0, lift=0):
    pts = [(-w/2, h)]+[(-w/2, z) for z in np.linspace(h*.95, r, 20)]+arc(-w/2+r, r, r, 180, 270, 24)[1:]+[(x, 0) for x in np.linspace(-w/2+r, w/2-r, 24)[1:]]+arc(w/2-r, r, r, 270, 360, 24)[1:]+[(w/2, z) for z in np.linspace(r, h, 20)[1:]]
    g = rail(pts)
    def f(x, y, z):
        a, b, c = g(x, y, z); return a*(1+taper*(c/h-.5)), b+y0, c+lift
    return panel('gusset', g.length, depth, .1, .22, mat, f, groove=0, step=.5)

def jhola(key):
    w, h, d, r = 34, 29, 11, 2.4; m, st, th = mats(key, S(0, -2, 5.2), grain=.8, mottled=.07); li = lining(); tp = .12; o = []
    cor = lambda x, y: np.where(y > 0, .25, r)
    F = upright(-d/2, 0, tp, h, .9, w); B = upright(d/2, 0, tp, h, -.5, w)
    o += [gusset(w-.3, h, r, d, m, 0, tp), panel('front', w, h, r, .26, st, F, puff=.35, corner=cor, step=.5), panel('rear', w, h, r, .26, m, B, corner=cor, step=.5)]
    o.append(panel('fl', w-.8, h-.8, r, .1, li, upright(-d/2+.26, .3, tp, h, .9, w), groove=0, corner=cor, step=.6)); o.append(panel('bl', w-.8, h-.8, r, .1, li, upright(d/2-.26, .3, tp, h, -.5, w), groove=0, corner=cor, step=.6))
    o.append(edge_stitch('sf', w, h, r, .13, th, F, inset=.45, gap=.75, length=.52, thick=.06))
    for nm, y0, bow in (('hf', -d/2, .9), ('hb', d/2+.3, -.5)):
        p = smooth_path([(-7.5, h-9), (-7.5, h-3), (-7.3, h+3), (-5, h+11.5), (0, h+14.2), (5, h+11.5), (7.3, h+3), (7.5, h-3), (7.5, h-9)], 300); fs = flat_strap(p)
        sg = -1 if nm == 'hf' else 1
        def H(x, y, z, fs=fs, y0=y0, bow=bow):
            a, b, c = fs(x, y, z); t = np.clip(c/h, 0, 1); lean = np.clip((c-h)/14, 0, 1)
            return a, y0+b-bow*(1-(2*a/w)**2)*t**2-(.55 if y0 < 0 else -.1)+(-sg)*lean*1.6, c
        o.append(panel(nm, fs.length, 2.3, .9, .34, m, H, groove=.36, step=.4)); o.append(edge_stitch(nm+'s', fs.length, 2.3, .9, .17, th, H, inset=.36, gap=.62, length=.42, thick=.05))
        if nm == 'hf':
            for x in (-7.5, 7.5):
                q = H(np.array([(-1 if x < 0 else 1)*(fs.length/2-1.2)]), np.array([0.]), np.array([.17])); o.append(dome(f'rv{x}', tuple(float(v[0]) for v in q), .52, .28, BRASS()))
    # something to carry
    loaf = plain('baguette', '#d08a3c', .6); tube('news', [(6, 1, 8), (7.5, 1.5, h+9)], 2.1, plain('news', '#f4f1ea', .8)); tube('news2', [(1, 1.5, 8), (1.6, 2.2, h+6.5)], 1.7, plain('n2', '#8fd0f2', .7))
    for n in ('news', 'news2'): o.append(bpy.data.objects[n])
    group('g', o, (0, 0, .15), (0, 0, -24)); return 40, (0, 9, 215, (0, 0, 21), 100)

def kandha(key):
    w, h, d, r = 23, 15.5, 6, 2.6; m, st, th = mats(key, S(0, -1.6, 3.4)); o = []
    cor = lambda x, y: np.where(y > 0, .3, r)
    o += [gusset(w-.3, h, r, d, m), panel('front', w, h, r, .24, m, upright(-d/2, 0, 0, h), puff=.4, corner=cor), panel('rear', w, h, r, .24, m, upright(d/2, 0, 0, h), corner=cor)]
    o.append(edge_stitch('sf', w, h, r, .12, th, upright(-d/2, 0, 0, h), gap=.5, length=.36, thick=.045))
    prof = [(d/2+.35, h-5)]+[(d/2+.35, z) for z in np.linspace(h-4.8, h-.4, 8)]+[(d/2+.35-1*(1-math.cos(a)), h-.4+1*math.sin(a)) for a in np.linspace(.1, math.pi/2, 12)]+[(y, h+.6+1.1*math.sin(math.pi*(y+d/2-.5)/(d-1.4))**.8) for y in np.linspace(d/2-.95, -d/2+.55, 16)]+[(-d/2+.2-1*math.sin(a), h-.4+1*math.cos(a)) for a in np.linspace(.1, math.pi/2, 12)]+[(-d/2-.85-.25*math.sin(t*math.pi), h-.6-10.2*t) for t in np.linspace(0, 1, 24)]
    g = rail(prof[::-1]); L = g.length; fw = w+.7
    def D(x, y, z):
        a, b, c = g(y, x, -np.asarray(z)); return b, a, c
    st = mats(key, S(0, -L/2+5.0, 3.2))[1]
    def D2(x, y, z): a, b, c = g(y, x, z); return b, a, c
    fl = panel('flap', fw, L, 2.6, .24, st, D2, corner=lambda x, y: np.where(y < 0, 3.2, .3)); o.append(fl)
    o.append(stitch('fs', ring_path(fw-.7, L-.7, 2.85, .5), .12, th, D2, length=.36, thick=.045))
    q = D2(np.array([0.]), np.array([-L/2+1.5]), np.array([.12])); o.append(dome('stud', tuple(float(v[0]) for v in q), .75, .4, BRASS()))
    p = smooth_path([(-w/2-.3, h-3.5), (-w/2-.6, h+2), (-w/2+1.5, h+12), (-3.5, h+19.5), (3.5, h+19.5), (w/2-1.5, h+12), (w/2+.6, h+2), (w/2+.3, h-3.5)], 320); fs = flat_strap(p, .9)
    o.append(panel('strap', fs.length, 1.9, .5, .26, m, fs, groove=.3, step=.4)); o.append(edge_stitch('ss', fs.length, 1.9, .5, .13, th, fs, inset=.3, gap=.5, length=.34, thick=.04))
    for s in (-1, 1): o.append(tube(f'd{s}', [(s*(w/2+.35)+1.35*x, .8-.35, h-3+1.0*y) for x, y in ring_path(1.9, 1.9, .5, .1)], .16, BRASS(), True))
    group('g', o, (0, 0, .12), (0, 0, -22)); return 27, (0, 9, 165, (0, 0, 17.6), 108)

def daftar(key):
    w, h, r = 35, 25, 2.2; m, st, th = mats(key, S(11.6, -6.2, 4.6), grain=.8, mottled=.07); o = []; cor = lambda x, y: np.where(y > 0, .4, r)
    al = plain('alu', '#c4c7cd', .32, .9); scr = plain('lid', '#d9dbe0', .3, .8)
    o += [panel('rear', w, h, r, .26, m, upright(.95, 0, 0, h), corner=cor, step=.5), panel('laptop', 31.5, 22.5, 1.3, 1.1, al, upright(.2, 7.6, 0, 22.5), groove=0, rimmed=0, step=.8)]
    F = upright(-.62, 0, 0, h, .25, w); o += [panel('front', w, h, r, .26, st, F, puff=.45, corner=cor, step=.5), edge_stitch('s', w, h, r, .13, th, F, inset=.45, gap=.75, length=.52, thick=.06)]
    li = lining(); p = [(0, 0), (0, 4.2)]+arc(-.5, 4.2, .5, 0, 180, 14)+[(-1, 0)]
    tab = rail([(0, z) for z in np.linspace(0, 5, 10)]); o.append(panel('tab', 5.5, 2.6, .6, .2, li, lambda x, y, z: (y-11, -1.15-z, x+h-1.6)))
    o.append(edge_stitch('ts', 5.5, 2.6, .6, .1, plain('t2', '#ffc2cf', .7), lambda x, y, z: (y-11, -1.15-z, x+h-1.6), inset=.36, gap=.6, length=.42, thick=.05))
    group('g', o, (0, 0, .15), (-7, 0, -20)); return 34, (0, 9, 190, (0, 2, 14.4), 108)

ALL = dict(batua=batua, patti=patti, safar=safar, peti=peti, chaabi=chaabi, jhola=jhola, kandha=kandha, daftar=daftar)
if __name__ == '__main__':
    import traceback
    out, w, h, spp, jobs = sys.argv[sys.argv.index('--')+1:][:5]; os.makedirs(out, exist_ok=True)
    for j in jobs.split(','):
        n, key = j.split(':'); dst = os.path.join(out, f'{n}-{key}.png')
        if os.path.exists(dst) and '--force' not in sys.argv: continue
        reset()
        try:
            size, cam = ALL[n](key); studio(size); camera(*cam); setup(int(w), int(h), int(spp)); shoot(dst)
        except Exception: traceback.print_exc()

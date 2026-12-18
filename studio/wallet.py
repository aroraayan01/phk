"""The talking wallet. blender -b -P wallet.py -- <outdir> <w> <h> <samples> <leather,..> <frame,.. or all>"""
import sys, os, math; sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from kit import *
W, HALF, SP = 12.8, 8.8, 2.3                  # mouth width, depth of each half, spine length
LEN = HALF*2+SP
FRAMES = 22
CAM = (30, 15, 74, (-.5, -1.2, 5.3), 100)
EYE = (2.35, .15, 1.25, 1.95)                 # across, past the lip, above the leather, radius

def eyes_2d(w, h):
    """Where the eyeballs land in the picture, so the site can draw moving pupils on them."""
    from bpy_extras.object_utils import world_to_camera_view as wcv
    from mathutils import Vector
    sc = bpy.context.scene; bpy.context.view_layer.update(); out = []
    for sx in (-1, 1):
        o = bpy.data.objects[f'eye{sx}']; c = o.matrix_world.translation; cam = sc.camera
        side = cam.matrix_world.to_quaternion() @ Vector((1, 0, 0)); a = wcv(sc, cam, c); b = wcv(sc, cam, c+side*EYE[3])
        out += [round(a.x, 4), round(1-a.y, 4), round(abs(b.x-a.x), 4)]
    return out
def angle(i): return 5+67*(i/(FRAMES-1))**1.08   # degrees the mouth is open

def hinge(open_deg):
    ph = math.pi-math.radians(open_deg); R = SP/ph
    def f(x, y, z):
        x, y, z = map(np.asarray, (x, y, z)); far = np.abs(y)-SP/2
        z = z+np.where(far > 0, .10*np.sin(np.clip(far/HALF, 0, 1)*math.pi)-.16*(x/(W/2))**2*np.clip(far/HALF, 0, 1), 0)*np.where(y > 0, -1, 0)
        u = np.clip(y+SP/2, 0, SP); a = u/R; over = np.maximum(y-SP/2, 0); low = np.minimum(y+SP/2, 0)
        Y = low+R*np.sin(a)+over*np.cos(ph); Z = R*(1-np.cos(a))+over*np.sin(ph)
        return x, Y-np.sin(a)*z, Z+np.cos(a)*z
    return f

def wallet(open_deg, key, tongue=True):
    c, e, th = LEATHERS[key]; D = hinge(open_deg); obs = []
    out = leather(c, e, name='out'); inn = leather('#d3134a', '#6d0a28', grain=1.5, rough=.5, name='lining', mottled=.07)
    thread = plain('thread', th, .7); thread2 = plain('thread2', '#ffc2cf', .7)
    obs.append(panel('shell', W, LEN, 1.0, .2, out, D, groove=.32))
    p = ring_path(W-.64, LEN-.64, .72, .43)
    obs.append(stitch('st-out', p, -.1, thread, D)); 
    obs.append(panel('liner', W-.9, LEN-.9, .6, .1, inn, D, at=(0, 0, .13), groove=0))
    cards = [('#fbf8ef', -.3), ('#8fd0f2', .3), ('#ffc81f', -.1)]
    for side in (-1, 1):
        for k, depth in enumerate((7.3, 6.0, 4.7)):
            z = .26+k*.17; edge = LEN/2-.36
            at = (0, side*(edge-depth/2), z)
            obs.append(panel(f'pocket{side}{k}', W-.75, depth, .55, .15, inn, D, at=at, groove=.26))
            q = [(x, side*(edge-depth+.22)) for x in np.arange(-W/2+1, W/2-.9, .43)]
            obs.append(stitch(f'ps{side}{k}', q, .06, thread2, D, at=(0, 0, z), closed=False, thick=.03))
            col, dx = cards[(k+(side > 0)) % 3]
            obs.append(panel(f'card{side}{k}', 8.56, 5.4, .32, .08, plain(f'card{side}{k}', col, .35), D, at=(dx, side*(edge-depth-.75+2.7), z-.07), groove=0, rimmed=0))
    if tongue:
        f = -(SP/2+HALF)
        path = smooth_path([(f+6.6, .9), (f+3.5, .88), (f+.6, .9), (f-.55, .52), (f-1.5, .07), (f-2.7, .05), (f-3.9, .32), (f-4.5, 1.15), (f-4.15, 2.0)], 320)
        g = rail(path[::-1]); L = g.length
        paper = plain('paper', '#ffffff', .8, image='receipt.png', spec=.2)
        obs.append(panel('receipt', L, 5.7, .02, .02, paper, lambda x, y, z: (lambda a, b, c: (b+.9, a, c))(*g(x, y, z)), groove=0, rimmed=0, step=.12)); obs[-1].visible_diffuse = False
    for sx in (-1, 1):
        ex, ey, ez = D(np.array([sx*EYE[0]]), np.array([LEN/2+EYE[1]]), np.array([-EYE[2]]))
        obs.append(ball(f'eye{sx}', (float(ex[0]), float(ey[0]), float(ez[0])), EYE[3]))
    return group('wallet', obs, loc=(0, 4.2, .12))

if __name__ == '__main__':
    out, w, h, spp, cols, fr = sys.argv[sys.argv.index('--')+1:]
    os.makedirs(out, exist_ok=True); fr = range(FRAMES) if fr == 'all' else [int(i) for i in fr.split(',')]
    if cols == 'eyes':
        import json
        res = []
        for i in range(FRAMES):
            reset(); wallet(angle(i), 'tan'); camera(*CAM); setup(int(w), int(h), 1); res.append(eyes_2d(int(w), int(h)))
        json.dump(res, open(os.path.join(out, 'eyes.json'), 'w')); sys.exit()
    for key in cols.split(','):
        for i in fr:
            dst = os.path.join(out, f'{key}-{i:02d}.png')
            if os.path.exists(dst) and '--force' not in sys.argv: continue
            reset(); wallet(angle(i), key); studio(20); camera(*CAM); setup(int(w), int(h), int(spp)); shoot(dst)

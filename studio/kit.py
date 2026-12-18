"""Leather kit: every product is made of flat panels that get bent into shape. Units are cm."""
import bpy, math, numpy as np, os
HERE = os.path.dirname(os.path.abspath(__file__))

LEATHERS = {  # sRGB hex: base, edge paint, thread
    'tan':     ('#b8621f', '#4a2410', '#f0dcb8'),
    'oxblood': ('#5a1016', '#24060a', '#c98a7c'),
    'black':   ('#17161a', '#0a0a0c', '#8d8a86'),
    'bottle':  ('#12402f', '#081c15', '#c9d6a4'),
    'tota':    ('#7fb52a', '#35500f', '#f2f6dc'),
}

def lin(h):
    h = h.lstrip('#'); c = [int(h[i:i+2], 16)/255 for i in (0, 2, 4)]
    return tuple((x/12.92 if x <= .04045 else ((x+.055)/1.055)**2.4) for x in c) + (1,)

def reset():
    bpy.ops.wm.read_factory_settings(use_empty=True)

# ---------- materials ----------
def leather(color, edge, grain=1.0, rough=.46, stamp=None, name='leather', mottled=.1):
    """stamp=(image, cx, cy, width, height) pressed into the hide, in flat panel cm."""
    m = bpy.data.materials.new(name); m.use_nodes = True
    n, l = m.node_tree.nodes, m.node_tree.links
    b = n['Principled BSDF']; uv = n.new('ShaderNodeUVMap'); uv.uv_map = 'flat'
    mp = n.new('ShaderNodeVectorMath'); mp.operation = 'SCALE'; mp.inputs['Scale'].default_value = grain/7
    l.new(uv.outputs[0], mp.inputs[0])
    g = n.new('ShaderNodeTexImage'); g.image = bpy.data.images.load(os.path.join(HERE, 'grain.exr'), check_existing=True)
    g.image.colorspace_settings.name = 'Non-Color'; l.new(mp.outputs[0], g.inputs[0])
    b2 = n.new('ShaderNodeBump'); b2.inputs['Strength'].default_value = .8; b2.inputs['Distance'].default_value = .03
    l.new(g.outputs['Color'], b2.inputs['Height'])
    last = b2
    big = n.new('ShaderNodeTexNoise'); big.inputs['Scale'].default_value = .55; big.inputs['Detail'].default_value = 3
    l.new(uv.outputs[0], big.inputs['Vector'])
    dark = tuple(c*(1-mottled*2) for c in lin(color)[:3])+(1,); lite = tuple(min(1, c*(1+mottled*1.6)) for c in lin(color)[:3])+(1,)
    ramp = n.new('ShaderNodeValToRGB'); ramp.color_ramp.elements[0].position = .32; ramp.color_ramp.elements[1].position = .7
    ramp.color_ramp.elements[0].color = dark; ramp.color_ramp.elements[1].color = lite
    l.new(big.outputs['Fac'], ramp.inputs[0])
    att = n.new('ShaderNodeAttribute'); att.attribute_name = 'rim'
    mix = n.new('ShaderNodeMixRGB'); mix.inputs[2].default_value = lin(edge)
    l.new(att.outputs['Fac'], mix.inputs[0]); l.new(ramp.outputs[0], mix.inputs[1]); col = mix.outputs[0]
    if stamp:
        img, cx, cy, w, h = stamp
        sep = n.new('ShaderNodeSeparateXYZ'); l.new(uv.outputs[0], sep.inputs[0])
        comb = n.new('ShaderNodeCombineXYZ')
        for ax, c, s in (('X', cx, w), ('Y', cy, h)):
            mr = n.new('ShaderNodeMapRange'); mr.clamp = False
            mr.inputs['From Min'].default_value = c-s/2; mr.inputs['From Max'].default_value = c+s/2
            l.new(sep.outputs[ax], mr.inputs['Value']); l.new(mr.outputs[0], comb.inputs[ax])
        t = n.new('ShaderNodeTexImage'); t.image = bpy.data.images.load(os.path.join(HERE, img), check_existing=True)
        t.image.colorspace_settings.name = 'Non-Color'; t.extension = 'CLIP'; t.interpolation = 'Cubic'
        l.new(comb.outputs[0], t.inputs[0])
        b3 = n.new('ShaderNodeBump'); b3.invert = True; b3.inputs['Strength'].default_value = 1; b3.inputs['Distance'].default_value = .085
        l.new(t.outputs['Color'], b3.inputs['Height']); l.new(last.outputs[0], b3.inputs['Normal']); last = b3
        dk = n.new('ShaderNodeMixRGB'); dk.blend_type = 'MULTIPLY'; dk.inputs[2].default_value = (.42, .38, .36, 1)
        l.new(t.outputs['Color'], dk.inputs[0]); l.new(col, dk.inputs[1]); col = dk.outputs[0]
    l.new(col, b.inputs['Base Color']); l.new(last.outputs[0], b.inputs['Normal'])
    b.inputs['Roughness'].default_value = rough; b.inputs['Specular IOR Level'].default_value = .5
    b.inputs['Coat Weight'].default_value = .12; b.inputs['Coat Roughness'].default_value = .35
    return m

def plain(name, color, rough=.5, metal=0, image=None, spec=.5):
    m = bpy.data.materials.new(name); m.use_nodes = True; b = m.node_tree.nodes['Principled BSDF']
    b.inputs['Base Color'].default_value = lin(color); b.inputs['Roughness'].default_value = rough
    b.inputs['Metallic'].default_value = metal; b.inputs['Specular IOR Level'].default_value = spec
    if image:
        t = m.node_tree.nodes.new('ShaderNodeTexImage'); t.image = bpy.data.images.load(os.path.join(HERE, image), check_existing=True)
        u = m.node_tree.nodes.new('ShaderNodeUVMap'); u.uv_map = 'unit'
        m.node_tree.links.new(u.outputs[0], t.inputs[0]); m.node_tree.links.new(t.outputs[0], b.inputs['Base Color'])
    return m

BRASS = lambda: plain('brass', '#d9a94e', .22, 1)
STEEL = lambda: plain('steel', '#c9cbd0', .2, 1)

# ---------- geometry ----------
def ticks(size, step):
    e = [0, .012, .03, .055, .085, .12, .17, .22, .26, .3, .34, .39, .46, .58, .75]
    e = [x for x in e if x < size*.42]
    inner = size-2*e[-1]; k = max(2, int(math.ceil(inner/step)))
    mid = [e[-1]+inner*i/k for i in range(1, k)]
    return np.array([x-size/2 for x in e+mid]+[size/2-x for x in reversed(e)])

def round_map(x, y, w, h, r):
    """Square corners to round corners without changing the grid. Returns x, y, distance to edge."""
    d = np.minimum(w/2-abs(x), h/2-abs(y))
    r = np.broadcast_to(np.asarray(r, float), x.shape) if np.ndim(r) else np.full(x.shape, float(r))
    r = np.maximum(r, 1e-6)
    a, b = abs(x)-(w/2-r), abs(y)-(h/2-r); c = (a > 0) & (b > 0); m = np.maximum(a, b)
    with np.errstate(all='ignore'):
        th = np.where(a >= b, b/np.where(a == 0, 1, a)*math.pi/4, math.pi/2-a/np.where(b == 0, 1, b)*math.pi/4)
    nx = np.where(c, np.sign(x)*(w/2-r+m*np.cos(th)), x); ny = np.where(c, np.sign(y)*(h/2-r+m*np.sin(th)), y)
    return nx, ny, np.where(c, r-m, d)

def make(name, verts, faces, mat, flat=None, unit=None, rim=None, smooth=True):
    me = bpy.data.meshes.new(name); me.from_pydata([tuple(map(float, v)) for v in verts], [], faces)
    idx = np.zeros(len(me.loops), int); me.loops.foreach_get('vertex_index', idx)
    for nm, dat in (('flat', flat), ('unit', unit)):
        if dat is not None:
            me.uv_layers.new(name=nm).data.foreach_set('uv', np.asarray(dat, float)[idx].ravel())
    if rim is not None:
        me.attributes.new('rim', 'FLOAT', 'POINT').data.foreach_set('value', np.asarray(rim, float))
    ob = bpy.data.objects.new(name, me); bpy.context.collection.objects.link(ob); me.materials.append(mat)
    if smooth: me.polygons.foreach_set('use_smooth', [True]*len(me.polygons))
    me.update(); return ob

ident = lambda x, y, z: (x, y, z)

def panel(name, w, h, r, t, mat, deform=ident, at=(0, 0, 0), groove=.3, depth=.028, puff=0, step=.3, corner=None, rimmed=.05):
    """A cut piece of leather. corner(x,y)->radius lets corners differ. at = flat offset before bending."""
    X, Y = np.meshgrid(ticks(w, step), ticks(h, step), indexing='ij'); s = X.shape; x, y = X.ravel(), Y.ravel()
    rr = corner(x, y) if corner else r
    nx, ny, d = round_map(x, y, w, h, rr); d = np.maximum(d, 0)
    e = min(t*.5, .09); k = np.clip(d/e, 0, 1); z = t/2-e+e*np.sqrt(1-(1-k)**2)
    if groove: z = z-depth*np.exp(-((d-groove)/.06)**2)
    if puff:
        q = np.clip(d/(min(w, h)*.4), 0, 1); z = z+puff*(q*q*(3-2*q))
    n = len(x); fx, fy = nx+at[0], ny+at[1]
    top = np.stack(deform(fx, fy, z+at[2]), 1); bot = np.stack(deform(fx, fy, -z+at[2]), 1)
    I = np.arange(n).reshape(s); f = []
    for i in range(s[0]-1):
        for j in range(s[1]-1):
            a, b, c, q = int(I[i, j]), int(I[i+1, j]), int(I[i+1, j+1]), int(I[i, j+1])
            f.append((a, b, c, q)); f.append((a+n, q+n, c+n, b+n))
    ring = [int(v) for v in list(I[:, 0])+list(I[-1, 1:])+list(I[-2::-1, -1])+list(I[0, -2:0:-1])]
    for a, b in zip(ring, ring[1:]+ring[:1]): f.append((b, a, a+n, b+n))
    flat = np.stack([nx, ny], 1); unit = np.stack([nx/w+.5, ny/h+.5], 1); rim = np.clip(1-d/rimmed, 0, 1) if rimmed else d*0
    return make(name, np.vstack([top, bot]), f, mat, np.vstack([flat, flat+7.3]), np.vstack([unit, unit]), np.hstack([rim, rim]))

def ring_path(w, h, r, gap):
    """Points and tangents around a rounded rectangle, evenly spaced."""
    r = max(r, .02); pts = []
    for cx, cy, a0 in ((w/2-r, h/2-r, 0), (-w/2+r, h/2-r, 90), (-w/2+r, -h/2+r, 180), (w/2-r, -h/2+r, 270)):
        for a in np.linspace(a0, a0+90, 14): pts.append((cx+r*math.cos(math.radians(a)), cy+r*math.sin(math.radians(a))))
    p = np.array(pts+pts[:1]); seg = np.hypot(*np.diff(p, axis=0).T); cum = np.r_[0, np.cumsum(seg)]
    k = int(round(cum[-1]/gap)); s = np.linspace(0, cum[-1], k, endpoint=False)+.01
    return np.stack([np.interp(s, cum, p[:, 0]), np.interp(s, cum, p[:, 1])], 1)

def capsule():
    v, f, m = [], [], 8; prof = [(-.5, .05), (-.46, .6), (-.36, .95), (-.18, 1), (.18, 1), (.36, .95), (.46, .6), (.5, .05)]
    for a, r in prof:
        for j in range(m): v.append((a, r*math.cos(2*math.pi*j/m), r*math.sin(2*math.pi*j/m)))
    for i in range(len(prof)-1):
        for j in range(m): f.append((i*m+j, i*m+(j+1) % m, (i+1)*m+(j+1) % m, (i+1)*m+j))
    return np.array(v), f
CAP = capsule()

def stitch(name, pts, z, mat, deform=ident, at=(0, 0, 0), length=.3, thick=.036, slant=.22, closed=True):
    """Thread that follows pts (flat cm) on the surface at height z, bent with the leather."""
    P = np.asarray(pts, float); nxt = np.roll(P, -1, 0); prv = np.roll(P, 1, 0)
    if not closed: nxt[-1] = P[-1]*2-P[-2]; prv[0] = P[0]*2-P[1]
    T = nxt-prv; T /= np.linalg.norm(T, axis=1)[:, None]; c, s = math.cos(slant), math.sin(slant)
    T = np.stack([T[:, 0]*c-T[:, 1]*s, T[:, 0]*s+T[:, 1]*c], 1); V, F = CAP; vs, fs = [], []
    for k, (p, t) in enumerate(zip(P, T)):
        bow = .014*(1-(V[:, 0]*2)**2)
        x = p[0]+V[:, 0]*length*t[0]-V[:, 1]*thick*t[1]; y = p[1]+V[:, 0]*length*t[1]+V[:, 1]*thick*t[0]
        vs.append(np.stack(deform(x+at[0], y+at[1], z+np.sign(z or 1)*(bow-.012)+V[:, 2]*thick+at[2]), 1))
        fs += [tuple(i+k*len(V) for i in q) for q in F]
    return make(name, np.vstack(vs), fs, mat)

def rail(points, up=None):
    """Bend a flat strip along a 2D polyline: x runs along it, z is the side it faces. Returns deform -> (a, width, b)."""
    p = np.array(points, float); seg = np.hypot(*np.diff(p, axis=0).T); cum = np.r_[0, np.cumsum(seg)]
    tan = np.gradient(p, cum, axis=0); tan /= np.linalg.norm(tan, axis=1)[:, None]
    def f(x, y, z):
        s = np.asarray(x, float)+cum[-1]/2
        a = np.interp(s, cum, p[:, 0]); b = np.interp(s, cum, p[:, 1])
        ta = np.interp(s, cum, tan[:, 0]); tb = np.interp(s, cum, tan[:, 1])
        over = np.where(s < 0, s, np.where(s > cum[-1], s-cum[-1], 0))
        return a+over*ta-tb*z, y, b+over*tb+ta*z
    f.length = cum[-1]; return f

def smooth_path(ctrl, n=240):
    """Catmull-Rom through control points."""
    c = np.array([2*np.array(ctrl[0])-np.array(ctrl[1])]+[np.array(q, float) for q in ctrl]+[2*np.array(ctrl[-1])-np.array(ctrl[-2])])
    out = []; k = len(ctrl)-1
    for i in range(k):
        a, b, cc, d = c[i:i+4]
        for t in np.linspace(0, 1, n//k, endpoint=i == k-1):
            out.append(.5*((2*b)+(-a+cc)*t+(2*a-5*b+4*cc-d)*t*t+(-a+3*b-3*cc+d)*t**3))
    return np.array(out)

def tube(name, pts, radius, mat, closed=False, res=10):
    cu = bpy.data.curves.new(name, 'CURVE'); cu.dimensions = '3D'; cu.bevel_depth = radius; cu.bevel_resolution = res; cu.use_fill_caps = True
    sp = cu.splines.new('POLY'); sp.points.add(len(pts)-1)
    for q, p in zip(sp.points, pts): q.co = (*map(float, p), 1)
    sp.use_cyclic_u = closed; sp.use_smooth = True
    ob = bpy.data.objects.new(name, cu); bpy.context.collection.objects.link(ob); cu.materials.append(mat); return ob

def dome(name, loc, r, h, mat, normal=(0, -1, 0)):
    """Rivet or press stud."""
    from mathutils import Vector
    prof = [(1, 0), (1, .25), (.93, .55), (.72, .84), (.4, .97), (.02, 1)]; m = 40
    v = [(r*a*math.cos(2*math.pi*j/m), r*a*math.sin(2*math.pi*j/m), h*b) for a, b in prof for j in range(m)]
    f = [(i*m+j, i*m+(j+1) % m, (i+1)*m+(j+1) % m, (i+1)*m+j) for i in range(len(prof)-1) for j in range(m)]
    ob = make(name, v, f, mat); ob.location = loc; ob.rotation_euler = Vector(normal).to_track_quat('Z', 'Y').to_euler(); return ob

def ball(name, loc, r):
    """Googly eye: glossy white plastic."""
    m = plain(name, '#ffffff', .12); b = m.node_tree.nodes['Principled BSDF']; b.inputs['Coat Weight'].default_value = 1; b.inputs['Coat Roughness'].default_value = .03
    b.inputs['Emission Color'].default_value = (1, 1, 1, 1); b.inputs['Emission Strength'].default_value = .4
    bpy.ops.mesh.primitive_uv_sphere_add(segments=64, ring_count=32, radius=r, location=loc); o = bpy.context.object; o.name = name
    bpy.ops.object.shade_smooth(); o.data.materials.append(m); return o

def group(name, obs, loc=(0, 0, 0), rot=(0, 0, 0)):
    e = bpy.data.objects.new(name, None); bpy.context.collection.objects.link(e)
    for o in obs: o.parent = e
    e.location = loc; e.rotation_euler = [math.radians(a) for a in rot]; return e

# ---------- studio ----------
def area(loc, target, sx, sy, power, color=(1, 1, 1)):
    from mathutils import Vector
    L = bpy.data.lights.new('a', 'AREA'); L.shape = 'RECTANGLE'; L.size = sx; L.size_y = sy; L.energy = power; L.color = color
    o = bpy.data.objects.new('a', L); bpy.context.collection.objects.link(o); o.location = loc
    o.rotation_euler = (Vector(target)-Vector(loc)).to_track_quat('-Z', 'Y').to_euler(); return o

def studio(size=20, floor=True, key=1.0):
    """size = rough object size in cm; lights scale with it so every product is lit the same."""
    k = size/20; sc = bpy.context.scene; P = 13000*k*k*key
    area((-26*k, -20*k, 36*k), (0, 0, 5*k), 30*k, 24*k, P*2.3, (1, .97, .93))
    area((36*k, -2*k, 20*k), (0, 0, 6*k), 8*k, 34*k, P*1.25, (.94, .97, 1))
    area((4*k, 32*k, 26*k), (0, 0, 8*k), 34*k, 12*k, P*1.1)
    area((6*k, -46*k, 9*k), (0, 0, 5*k), 34*k, 18*k, P*.5)
    w = bpy.data.worlds.new('w'); sc.world = w; w.use_nodes = True
    w.node_tree.nodes['Background'].inputs[0].default_value = (.9, .94, 1, 1); w.node_tree.nodes['Background'].inputs[1].default_value = .32
    if floor:
        s = 30*size; ob = make('floor', [(-s, -s, 0), (s, -s, 0), (s, s, 0), (-s, s, 0)], [(0, 1, 2, 3)], plain('floor', '#ffffff', .9)); ob.is_shadow_catcher = True

def camera(yaw, pitch, dist, target, lens=85, shift=(0, 0), fstop=None):
    from mathutils import Vector
    c = bpy.data.cameras.new('c'); o = bpy.data.objects.new('c', c); bpy.context.collection.objects.link(o); c.lens = lens; c.clip_end = 5000
    y, p = math.radians(yaw), math.radians(pitch); t = Vector(target)
    o.location = t+Vector((math.sin(y)*math.cos(p), -math.cos(y)*math.cos(p), math.sin(p)))*dist
    o.rotation_euler = (t-o.location).to_track_quat('-Z', 'Y').to_euler(); c.shift_x, c.shift_y = shift
    if fstop: c.dof.use_dof = True; c.dof.focus_distance = dist; c.dof.aperture_fstop = fstop
    bpy.context.scene.camera = o; return o

def setup(w, h, samples=96):
    sc = bpy.context.scene; sc.render.engine = 'CYCLES'; p = bpy.context.preferences.addons['cycles'].preferences
    for kind in ('OPTIX', 'CUDA'):
        try:
            p.compute_device_type = kind; p.get_devices()
            if any(d.type == kind for d in p.devices):
                for d in p.devices: d.use = d.type == kind
                sc.cycles.device = 'GPU'; break
        except Exception: pass
    sc.cycles.samples = samples; sc.cycles.use_adaptive_sampling = True; sc.cycles.adaptive_threshold = .05; sc.cycles.use_denoising = True
    sc.cycles.denoiser = 'OPENIMAGEDENOISE'; sc.cycles.max_bounces = 5; sc.render.use_persistent_data = True
    sc.render.resolution_x, sc.render.resolution_y = w, h; sc.render.film_transparent = True
    sc.view_settings.view_transform = 'AgX'; sc.view_settings.look = 'AgX - Punchy'
    sc.render.image_settings.file_format = 'PNG'; sc.render.image_settings.color_mode = 'RGBA'

def shoot(path):
    bpy.context.scene.render.filepath = path; bpy.ops.render.render(write_still=True)

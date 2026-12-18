"""Seamless pebbled-leather height map, 7 x 7 cm."""
import bpy, numpy as np, os
H=os.path.dirname(os.path.abspath(__file__)); N=1536; C=38; rng=np.random.default_rng(7)
P=rng.random((C,C,2))*.9+.05; amp=rng.random((C,C))*.5+.6
def per(n,seed):
    r=np.random.default_rng(seed).random((n,n)); t=np.arange(N)/N*n; i=t.astype(int); f=t-i; f=f*f*(3-2*f); j=(i+1)%n
    a=r[i][:,i]; b=r[j][:,i]; c=r[i][:,j]; d=r[j][:,j]; fy=f[:,None]; fx=f[None]
    return (a*(1-fy)+b*fy)*(1-fx)+(c*(1-fy)+d*fy)*fx
wx=(per(60,1)-.5)*.5+(per(140,2)-.5)*.25; wy=(per(60,3)-.5)*.5+(per(140,4)-.5)*.25
g=np.arange(N)/N*C; gy,gx=np.meshgrid(g,g,indexing='ij'); gx=gx+wx; gy=gy+wy; ix=np.floor(gx).astype(int); iy=np.floor(gy).astype(int)
F1=np.full((N,N),9.); F2=np.full((N,N),9.); A=np.zeros((N,N))
for dy in (-1,0,1):
    for dx in (-1,0,1):
        cx,cy=(ix+dx)%C,(iy+dy)%C; p=P[cy,cx]; d=np.hypot(ix+dx+p[...,0]-gx,iy+dy+p[...,1]-gy)
        near=d<F1; F2=np.where(near,F1,np.minimum(F2,d)); A=np.where(near,amp[cy,cx],A); F1=np.where(near,d,F1)
edge=np.clip((F2-F1)/.45,0,1); h=np.sqrt(1-(1-edge)**2)*A*(1-.25*F1)
h=h+.22*per(300,5)+.12*per(620,6); h=(h-h.min())/(h.max()-h.min())
im=bpy.data.images.new('g',N,N,float_buffer=True,is_data=True); b=np.ones((N,N,4),np.float32); b[...,:3]=h[...,None]; im.pixels.foreach_set(b.ravel())
im.file_format='OPEN_EXR'; im.filepath_raw=os.path.join(H,'grain.exr'); im.save(); print('grain ok',h.mean())

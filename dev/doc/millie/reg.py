import trace_pose as t, numpy as np, cv2
def inkimg(k):
    f,d=t.POSES[k]; a=t.load(f,d); lum=a@[0.299,0.587,0.114]
    m=(lum<110).astype(np.float32)
    return cv2.GaussianBlur(m,(0,0),3)
def reg(k, y0=40, y1=300, motion=cv2.MOTION_AFFINE):
    A=inkimg('idle'); B=inkimg(k)
    mask=np.zeros(A.shape,np.uint8); mask[y0:y1,60:450]=1
    w=np.eye(2,3,dtype=np.float32)
    _,w=cv2.findTransformECC(A,B,w,motion,(cv2.TERM_CRITERIA_EPS|cv2.TERM_CRITERIA_COUNT,300,1e-6),mask,5)
    M=np.vstack([w,[0,0,1]]); Inv=np.linalg.inv(M)[:2]  # donor -> idle
    warped=cv2.warpAffine(B,w,(512,512),flags=cv2.INTER_LINEAR+cv2.WARP_INVERSE_MAP)
    score=float((np.minimum(A,warped)*mask).sum()/max(1e-6,(A*mask).sum()))
    return Inv,score
if __name__=='__main__':
    for k in ['calm','eager','sorry','angry','happy','celebrate','sleep','wave','wait','work']:
        try:
            Inv,s=reg(k); print(k, np.round(Inv,3).tolist(), round(s,3))
        except Exception as e: print(k,'fail',e)

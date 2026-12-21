"""Local fallback for sparse scans. Read Poppler PPM and emit one PGM."""
import sys
from PIL import Image, ImageOps, ImageFilter, ImageChops

source = Image.open(sys.stdin.buffer)
if source.format != 'PPM' or source.width*source.height > 11000000:
    raise ValueError('Raster size')
source = source.convert('RGB')
if sys.argv[1] == 'color':
    # Brightest channel suppresses colored security patterns behind dark ink.
    r,g,b = source.split()
    gray = ImageChops.lighter(ImageChops.lighter(r,g),b)
    gray = ImageOps.autocontrast(gray.filter(ImageFilter.GaussianBlur(1)),cutoff=1)
else:
    gray = source.convert('L').filter(ImageFilter.GaussianBlur(1.5))
    bg = gray.filter(ImageFilter.BoxBlur(24))
    gray = ImageChops.subtract(bg,gray).point(lambda x: 0 if x>24 else 255)

# Projection profile for mild page skew. Ignore long solid regions.
thumb=gray.copy()
thumb.thumbnail((700,700))
mask=thumb.point(lambda x:255 if x<110 else 0)
def score(angle):
    rows=mask.rotate(angle).resize((1,mask.height),Image.Resampling.BOX)
    vals=rows.tobytes()
    return sum(min(abs(x-y),60)**2 for x,y in zip(vals,vals[1:]))
best=max(range(-6,7),key=score)
if best and score(best)>1.3*score(0):
    gray=gray.rotate(best,Image.Resampling.BICUBIC,expand=True,fillcolor=255)
gray.save(sys.stdout.buffer,format='PPM')

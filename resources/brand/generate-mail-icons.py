"""Íconos de los correos (PNG, porque Gmail y Outlook no muestran SVG). Uso: python3 resources/brand/generate-mail-icons.py
Dibuja cada ícono a 4x y lo reduce para que los bordes salgan suaves. Salida: public/brand/mail/*.png (176 px, se muestran a 44 px)."""
from PIL import Image, ImageDraw
import os

OUT = os.path.join(os.path.dirname(__file__), '..', '..', 'public', 'brand', 'mail')
S, K = 176, 4
BLUE, W = (31, 63, 208, 255), (255, 255, 255, 255)

def canvas():
    im = Image.new('RGBA', (S * K, S * K), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    d.rounded_rectangle((0, 0, S * K - 1, S * K - 1), radius=44 * K, fill=BLUE)
    return im, d

def p(*v):
    return [x * K for x in v]

def save(im, name):
    os.makedirs(OUT, exist_ok=True)
    im.resize((S, S), Image.LANCZOS).save(os.path.join(OUT, name + '.png'))

def redes():
    im, d = canvas()
    d.rounded_rectangle(p(40, 44, 136, 110), radius=18 * K, fill=W)
    d.polygon(p(62, 106, 62, 136, 92, 108), fill=W)
    for x in (68, 88, 108):
        d.ellipse(p(x - 6, 71, x + 6, 83), fill=BLUE)
    save(im, 'redes')

def diseno():
    im, d = canvas()
    d.rounded_rectangle(p(40, 40, 106, 106), radius=14 * K, outline=W, width=8 * K)
    d.rounded_rectangle(p(70, 70, 136, 136), radius=14 * K, fill=W)
    save(im, 'diseno')

def web():
    im, d = canvas()
    d.rounded_rectangle(p(34, 42, 142, 134), radius=14 * K, outline=W, width=8 * K)
    d.rectangle(p(34, 66, 142, 74), fill=W)
    for x in (52, 66, 80):
        d.ellipse(p(x - 4, 50, x + 4, 58), fill=W)
    d.rectangle(p(50, 92, 126, 98), fill=W)
    d.rectangle(p(50, 108, 100, 114), fill=W)
    save(im, 'web')

def publicidad():
    im, d = canvas()
    for r, c in ((52, W), (38, BLUE), (24, W), (10, BLUE)):
        d.ellipse(p(88 - r, 88 - r, 88 + r, 88 + r), fill=c)
    save(im, 'publicidad')

def audiovisual():
    im, d = canvas()
    d.ellipse(p(36, 36, 140, 140), outline=W, width=8 * K)
    d.polygon(p(77, 60, 77, 116, 120, 88), fill=W)
    save(im, 'audiovisual')

def eventos():
    im, d = canvas()
    d.rounded_rectangle(p(32, 58, 144, 128), radius=14 * K, fill=W)
    d.rounded_rectangle(p(60, 44, 100, 66), radius=8 * K, fill=W)
    d.ellipse(p(64, 66, 112, 114), fill=BLUE)
    d.ellipse(p(76, 78, 100, 102), fill=W)
    d.ellipse(p(120, 70, 132, 82), fill=BLUE)
    save(im, 'eventos')

for f in (redes, diseno, web, publicidad, audiovisual, eventos):
    f()

#!/usr/bin/env python3
"""Tests de bout en bout dans un vrai navigateur (Playwright + Chrome) contre « php -S ».

Prérequis : python3, `pip install playwright pillow`, Chrome/Chromium installé, PHP.
    python3 tests/e2e/run.py [--chrome /usr/bin/google-chrome] [--shots DIR] [--gallery DIR] [--axe PATH/axe.min.js]

Sans --gallery, une galerie synthétique est générée dans un dossier temporaire.
"""
from __future__ import annotations

import argparse
import os
import shutil
import socket
import subprocess
import sys
import tempfile
import time
from pathlib import Path

from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
VIEW = {"width": 1280, "height": 720}


def eye(shift: int, size=(480, 540)) -> Image.Image:
    im = Image.new("RGB", size, (30, 40, 60))
    d = ImageDraw.Draw(im)
    for i, (x, y, r, c) in enumerate([(120, 150, 60, (220, 60, 60)), (300, 300, 90, (60, 200, 90)), (200, 420, 40, (240, 220, 60))]):
        s = shift * (i + 1) * 0.8
        d.ellipse((x - r + s, y - r, x + r + s, y + r), fill=c)
    return im


def make_gallery(base: Path) -> None:
    (base / "2026/11/30").mkdir(parents=True)
    sbs = Image.new("RGB", (960, 540))
    sbs.paste(eye(-6), (0, 0))
    sbs.paste(eye(6), (480, 0))
    sbs.save(base / "2026/11/30/11_41_52.3D.HSBS.png")
    mono = Image.new("RGB", (960, 540), (60, 60, 90))
    ImageDraw.Draw(mono).rectangle((100, 100, 860, 440), outline=(255, 255, 255), width=8)
    mono.save(base / "2026/11/30/11_42_00.jpg")
    tab = Image.new("RGB", (960, 540))
    tab.paste(eye(-5, (480, 270)).resize((960, 270)), (0, 0))
    tab.paste(eye(5, (480, 270)).resize((960, 270)), (0, 270))
    tab.save(base / "2026/11/30/11_42_10.3D.HTAB.jpg")
    (base / "notes.txt").write_text("pas une image\n")
    (base / ".prive").mkdir()
    mono.save(base / ".prive/cache.jpg")


def free_port() -> int:
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


class Checker:
    def __init__(self) -> None:
        self.failures: list[str] = []
        self.count = 0

    def check(self, ok: bool, label: str) -> None:
        self.count += 1
        print(("  ok   " if ok else "  FAIL ") + label)
        if not ok:
            self.failures.append(label)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--chrome", default=os.environ.get("E2E_CHROME", shutil.which("google-chrome") or shutil.which("chromium") or ""))
    ap.add_argument("--shots", type=Path)
    ap.add_argument("--gallery", type=Path)
    ap.add_argument("--axe", type=Path, default=os.environ.get("E2E_AXE"))
    ap.add_argument("--dir", default="2026/11/30", help="dossier de la galerie à ouvrir")
    args = ap.parse_args()

    tmp = Path(tempfile.mkdtemp(prefix="s3d-e2e-"))
    gallery = args.gallery or tmp / "photos"
    if not args.gallery:
        make_gallery(gallery)
    cache = tmp / "cache"
    port = free_port()
    env = dict(os.environ, STEREO3D_CACHE=str(cache))
    server = subprocess.Popen(
        ["php", str(ROOT / "bin/stereo3d-gallery"), str(gallery), f"--port={port}"],
        stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env=env,
    )
    base = f"http://127.0.0.1:{port}/"
    for _ in range(50):
        try:
            socket.create_connection(("127.0.0.1", port), timeout=0.2).close()
            break
        except OSError:
            time.sleep(0.1)
    c = Checker()
    errors: list[str] = []
    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(executable_path=args.chrome or None, args=["--no-sandbox"])
            page = browser.new_page(viewport=VIEW)
            page.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
            page.on("pageerror", lambda e: errors.append(str(e)))
            page.clock.install()
            page.goto(f"{base}?dir={args.dir}")
            run_checks(page, c, args, base)
            browser.close()
    finally:
        server.terminate()
        shutil.rmtree(tmp, ignore_errors=True)
    c.check(not errors, f"aucune erreur console/JS {errors[:3] if errors else ''}")
    print(f"\n{c.count - len(c.failures)}/{c.count} vérifications réussies")
    return 1 if c.failures else 0


def eye_info(page, side: str) -> dict:
    return page.evaluate(
        """(side) => {
            const g = document.querySelector('.eye--' + side);
            const crop = g.querySelector('svg');
            return {
                hidden: g.getAttribute('display') === 'none',
                x: parseFloat(crop.getAttribute('x')), y: parseFloat(crop.getAttribute('y')),
                w: parseFloat(crop.getAttribute('width')), h: parseFloat(crop.getAttribute('height')),
                viewBox: crop.getAttribute('viewBox'), filter: g.getAttribute('filter'),
                blend: g.classList.contains('eye--blend'),
            };
        }""",
        side,
    )


def run_checks(page, c: Checker, args, base: str) -> None:
    shots = args.shots
    if shots:
        shots.mkdir(parents=True, exist_ok=True)

    def shot(name: str) -> None:
        if shots:
            page.screenshot(path=str(shots / f"{name}.png"))

    print("Page de galerie")
    c.check(page.locator("a.skip-link").count() == 1, "lien d'évitement présent")
    c.check(page.locator("main#main").count() == 1 and page.locator("h1").count() == 1, "un <main> et un <h1>")
    c.check(page.locator("nav[aria-label] [aria-current=page]").count() == 1, "fil d'Ariane avec aria-current")
    thumbs = page.locator("a.thumb")
    n = thumbs.count()
    c.check(n >= 1, f"{n} vignette(s)")
    c.check(all(page.locator("a.thumb img").nth(i).get_attribute("alt") for i in range(n)), "chaque vignette a un texte alternatif")
    c.check(page.locator("dialog#viewer").evaluate("d => !d.open"), "visionneuse fermée au départ")
    if args.axe and Path(args.axe).is_file():
        page.evaluate(Path(args.axe).read_text())  # évaluation via CDP : la CSP de la page n'est pas contournée pour le reste
        res = page.evaluate("async () => (await axe.run(document, {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
        c.check(res == [], f"axe (page de galerie) : {res}")

    print("Ouverture de la visionneuse")
    thumbs.first.click()
    page.wait_for_function("document.querySelector('#viewer').open")
    page.wait_for_function("!document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.evaluate("document.querySelector('#viewer-svg').tagName.toLowerCase()") == "svg", "rendu SVG")
    c.check(page.locator("canvas").count() == 0, "aucun <canvas>")
    c.check("#photo=" in page.url, "adresse partageable (#photo=…)")
    c.check(page.get_attribute("#viewer-stage", "aria-label").startswith("Photo 1 sur"), "diapositive nommée « Photo 1 sur … »")
    c.check(page.get_attribute("#viewer-alt", "id") == "viewer-alt" and page.inner_text("#viewer-title").startswith("Photo 1"), "titre de la boîte de dialogue")
    c.check(page.get_attribute("#viewer-svg", "role") == "img", "le SVG est une image nommée")
    c.check(page.evaluate("document.activeElement.id") == "viewer-close", "focus initial dans la boîte (bouton Fermer)")

    print("Modes d'affichage (photo 1 : 3D côte à côte demi-largeur)")
    first_layout = page.evaluate("JSON.parse(document.getElementById('gallery-data').textContent).photos[0].layout")
    c.check(first_layout == "hsbs", "première photo détectée en HSBS depuis son nom")
    page.select_option("#viewer-mode", "2d")
    L, R = eye_info(page, "left"), eye_info(page, "right")
    c.check(R["hidden"], "2D : un seul œil affiché")
    c.check(L["viewBox"].startswith("0 0 480 540"), f"2D : seule la partie gauche est lue ({L['viewBox']})")
    c.check(abs(L["w"] / L["h"] - 16 / 9) < 0.02, "2D : vue gauche remise au rapport 16/9")
    shot("mode-2d")

    page.select_option("#viewer-mode", "sbs")
    L, R = eye_info(page, "left"), eye_info(page, "right")
    c.check(not R["hidden"] and abs(L["w"] - 640) < 1 and abs(R["x"] - 640) < 1, f"SBS : moitiés d'écran (L {L['x']:.0f}+{L['w']:.0f}, R {R['x']:.0f})")
    c.check(abs(L["h"] - 720) < 1, "SBS : hauteur pleine")
    shot("mode-sbs")

    page.select_option("#viewer-mode", "tab")
    L, R = eye_info(page, "left"), eye_info(page, "right")
    c.check(abs(L["h"] - 360) < 1 and abs(R["y"] - 360) < 1 and abs(L["w"] - 1280) < 1, "TAB : moitiés haute et basse")
    shot("mode-tab")

    page.select_option("#viewer-mode", "parallel")
    L, R = eye_info(page, "left"), eye_info(page, "right")
    c.check(abs(L["w"] / L["h"] - 16 / 9) < 0.02 and abs(R["x"] - 640) < 1, "côte à côte sans déformation (16/9 par œil)")
    shot("mode-parallel")

    for mode in ("ana-dubois", "ana-color", "ana-gray", "ana-gm"):
        page.select_option("#viewer-mode", mode)
        L, R = eye_info(page, "left"), eye_info(page, "right")
        c.check(L["filter"] == f"url(#f-{mode}-left)" and R["filter"] == f"url(#f-{mode}-right)" and R["blend"], f"{mode} : filtres SVG + fusion « screen »")
        c.check(L["viewBox"] != R["viewBox"], f"{mode} : les deux yeux lisent des moitiés différentes")
        shot(f"mode-{mode}")
    c.check(page.evaluate("getComputedStyle(document.querySelector('.eye--right')).mixBlendMode") == "screen", "mix-blend-mode: screen appliqué")

    page.select_option("#viewer-mode", "sbs")
    before = eye_info(page, "left")["viewBox"]
    page.check("#viewer-swap")
    after = eye_info(page, "left")["viewBox"]
    c.check(before != after, f"« Inverser les yeux » échange les vues ({before} → {after})")
    page.uncheck("#viewer-swap")

    print("Photo 2D sur affichage 3D, photo 3D sur affichage 2D")
    page.focus("#viewer-close")
    page.keyboard.press("ArrowRight")
    page.wait_for_function("document.querySelector('#viewer-title').textContent.startsWith('Photo 2')")
    page.wait_for_function("!document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    layout2 = page.evaluate("JSON.parse(document.getElementById('gallery-data').textContent).photos[1].layout")
    if layout2 == "2d":
        L, R = eye_info(page, "left"), eye_info(page, "right")
        c.check(L["viewBox"] == R["viewBox"] and not R["hidden"], f"photo 2D en SBS : répétée à gauche et à droite ({L['viewBox']})")
        shot("photo2d-en-sbs")

    print("Plein écran")
    label = page.inner_text("#viewer-fullscreen").strip()
    page.click("#viewer-fullscreen")
    page.wait_for_function("!!document.fullscreenElement")
    c.check(page.evaluate("document.fullscreenElement.tagName") == "HTML", "le bouton passe la page en plein écran")
    c.check(page.evaluate("document.getElementById('viewer').open"), "la visionneuse reste ouverte")
    page.wait_for_timeout(300)
    c.check(page.evaluate("document.elementFromPoint(innerWidth / 2, innerHeight / 2).closest('#viewer') !== null"), "la visionneuse est devant la page (couche supérieure)")
    c.check("#photo=" in page.url, "l'adresse de la photo est conservée")
    c.check(page.inner_text("#viewer-fullscreen").strip() != label, "le bouton propose de quitter")
    page.wait_for_timeout(300)
    c.check(page.evaluate("(() => { const r = document.querySelector('#viewer-stage svg').getBoundingClientRect(); return r.width >= innerWidth - 2; })()"), "la scène occupe toute la largeur")
    if args.shots:
        page.screenshot(path=str(args.shots / "plein-ecran.png"))
    page.click("#viewer-fullscreen")
    page.wait_for_function("!document.fullscreenElement")
    c.check(page.inner_text("#viewer-fullscreen").strip() == label, "retour au libellé d'origine")
    page.keyboard.press("f")
    page.wait_for_function("!!document.fullscreenElement")
    c.check(True, "la touche F active le plein écran")
    page.keyboard.press("f")
    page.wait_for_function("!document.fullscreenElement")
    print("Contrôles qui se masquent")
    page.mouse.move(300, 300)
    page.mouse.move(320, 310)
    c.check(not page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "visibles après un mouvement de souris")
    page.clock.run_for(4500)
    c.check(not page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "toujours visibles à 4,5 s")
    page.clock.run_for(800)
    c.check(page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "masqués après 5 s sans mouvement")
    page.wait_for_timeout(400)  # fin de la transition CSS (temps réel)
    c.check(page.evaluate("getComputedStyle(document.querySelector('#viewer-top')).opacity") == "0", "barre du haut transparente")
    shot("controles-masques")
    page.mouse.move(500, 400)
    c.check(not page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "réapparaissent au mouvement")
    page.keyboard.press("Tab")
    page.clock.run_for(6000)
    c.check(not page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "le focus clavier garde les contrôles visibles")

    print("Clavier, diaporama, vitesse")
    page.focus("#viewer-close")
    t0 = page.inner_text("#viewer-title")
    page.keyboard.press("ArrowLeft")
    page.wait_for_function("t => document.querySelector('#viewer-title').textContent !== t", arg=t0)
    c.check(True, "flèche gauche : photo précédente")
    page.keyboard.press("End")
    c.check(page.inner_text("#viewer-title").startswith(f"Photo {page.locator('a.thumb').count()}"), "Fin : dernière photo")
    page.keyboard.press("Home")
    c.check(page.inner_text("#viewer-title").startswith("Photo 1 "), "Début : première photo")
    page.wait_for_function("!document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.inner_text("#viewer-interval").strip() == "Vitesse : 5/8 (5 s)", "vitesse initiale 5/8 (5 s)")
    page.keyboard.press("+")
    c.check(page.inner_text("#viewer-interval").strip() == "Vitesse : 6/8 (3 s)", "« + » : le niveau monte, l'intervalle raccourcit (3 s)")
    page.keyboard.press("-")
    page.keyboard.press("-")
    c.check(page.inner_text("#viewer-interval").strip() == "Vitesse : 4/8 (8 s)", "« - » : le niveau baisse, l'intervalle s'allonge (8 s)")
    page.click("#viewer-faster")
    c.check(page.inner_text("#viewer-interval").strip() == "Vitesse : 5/8 (5 s)", "bouton « + » : niveau +1")
    c.check(page.get_attribute("#viewer-live", "aria-live") == "polite", "annonces actives à l'arrêt")
    page.focus("#viewer")  # Espace sur un bouton activerait ce bouton ; ici on veut le raccourci global
    page.keyboard.press(" ")
    page.wait_for_timeout(100)
    c.check(page.get_attribute("#viewer-play", "aria-label") == page.get_attribute("#viewer-play", "data-pause"), "Espace : lecture lancée, bouton devient « pause »")
    c.check(page.get_attribute("#viewer-live", "aria-live") == "off", "pas d'annonce pendant la lecture automatique (APG)")
    t1 = page.inner_text("#viewer-title")
    page.clock.run_for(5200)
    page.wait_for_function("t => document.querySelector('#viewer-title').textContent !== t", arg=t1)
    c.check(True, "le diaporama passe à la photo suivante après l'intervalle")
    page.keyboard.press(" ")
    page.wait_for_timeout(100)
    t2 = page.inner_text("#viewer-title")
    page.clock.run_for(12000)
    c.check(page.inner_text("#viewer-title") == t2, "en pause, la photo ne change plus")
    c.check(page.inner_text("#viewer-status") != "", "changement de vitesse / lecture annoncé (role=status)")

    if args.axe and Path(args.axe).is_file():
        res = page.evaluate("async () => (await axe.run(document.querySelector('#viewer'), {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
        c.check(res == [], f"axe (visionneuse ouverte) : {res}")

    print("Fermeture")
    page.keyboard.press("Escape")
    page.wait_for_function("!document.querySelector('#viewer').open")
    c.check("#photo=" not in page.url, "l'adresse revient à la galerie")
    c.check(page.evaluate("document.activeElement.classList.contains('thumb')"), "le focus revient sur la vignette d'origine")

    print("Serveur")
    for path, status in (("?thumb=../../etc/passwd", 404), ("?dir=.prive", 404), ("?dir=../", 404), ("notes.txt", 404), ("?asset=viewer.js", 200)):
        r = page.request.get(base + path)
        c.check(r.status == status, f"GET {path} -> {r.status}")
    r = page.request.get(base + "?asset=viewer.css")
    c.check("default-src 'none'" in r.headers.get("content-security-policy", ""), "en-tête Content-Security-Policy présent")


if __name__ == "__main__":
    sys.exit(main())

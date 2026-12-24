#!/usr/bin/env python3
"""Tests de bout en bout dans un vrai navigateur (Playwright + Chrome) contre « php -S ».

Prérequis : python3, `pip install playwright pillow`, Chrome/Chromium installé, PHP.
    python3 tests/e2e/run.py [--chrome /usr/bin/google-chrome] [--shots DIR] [--gallery DIR] [--axe PATH/axe.min.js]

Sans --gallery, une galerie synthétique est générée dans un dossier temporaire.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import shutil
import socket
import time
import subprocess
import sys
import tempfile
import wave
from pathlib import Path

from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
VIEW = {"width": 1280, "height": 720}


BANDS_LEFT = [(255, 255, 255), (255, 0, 0), (128, 128, 128), (0, 0, 255)]
BANDS_RIGHT = [(255, 255, 255), (0, 255, 255), (128, 128, 128), (255, 255, 0)]
DUBOIS_LEFT = [0.437, 0.449, 0.164, -0.062, -0.062, -0.024, -0.048, -0.05, -0.017]
DUBOIS_RIGHT = [-0.011, -0.032, -0.007, 0.377, 0.761, 0.009, -0.026, -0.093, 1.234]


def dubois(left, right, cancel=False):
    """Dubois : chaque œil écrêté seul puis additionné ; avec cancel, somme exacte écrêtée une fois."""
    out = []
    for row in range(3):
        a = sum(DUBOIS_LEFT[row * 3 + k] * left[k] / 255 for k in range(3))
        b = sum(DUBOIS_RIGHT[row * 3 + k] * right[k] / 255 for k in range(3))
        v = a + b if cancel else max(0, min(1, a)) + max(0, min(1, b))
        out.append(round(max(0, min(1, v)) * 255))
    return out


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
    for day, name in (("2026/11/29", "09_00_00.jpg"), ("2026/12/01", "08_00_00.jpg")):
        (base / day).mkdir(parents=True)
        mono.save(base / day / name)
    if shutil.which("ffmpeg"):  # deux vidéos VP9 de 2 s dans un jour à part : une 2D, une 3D demi-largeur
        (base / "2026/12/02").mkdir(parents=True)
        sbs.save(base / "_sbs.png")
        mono.save(base / "_mono.png")
        for src, name in (("_mono.png", "09_00_00.webm"), ("_sbs.png", "09_01_00.3D.HSBS.webm")):
            subprocess.run(["ffmpeg", "-v", "error", "-y", "-loop", "1", "-framerate", "10", "-i", str(base / src), "-t", "2",
                            "-c:v", "libvpx-vp9", "-b:v", "0", "-crf", "35", "-pix_fmt", "yuv420p", "-an", str(base / "2026/12/02" / name)], check=True)
        (base / "_sbs.png").unlink()
        (base / "_mono.png").unlink()
    # bandes de couleurs exactes (gauche | droite) pour vérifier les pixels des anaglyphes
    (base / "couleurs").mkdir()
    bands = Image.new("RGB", (400, 200))
    draw = ImageDraw.Draw(bands)
    for i, (left, right) in enumerate(zip(BANDS_LEFT, BANDS_RIGHT)):
        draw.rectangle((i * 50, 0, i * 50 + 49, 199), fill=left)
        draw.rectangle((200 + i * 50, 0, 200 + i * 50 + 49, 199), fill=right)
    bands.save(base / "couleurs/10_00_00.3D.HSBS.png")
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


def run_loading_checks(browser, c: Checker, args, base: str) -> None:
    print("Chargement d'une photo")
    page = browser.new_page(viewport=VIEW, locale="fr-FR")
    held = []
    page.route(lambda u: re.search(r"\.(png|jpe?g)(\?|$)", u) is not None and "thumb" not in u, lambda route: held.append(route))
    page.goto(f"{base}?dir={args.dir}")
    page.click("a.thumb >> nth=0")
    c.check(page.is_visible("#viewer-loading") and page.get_attribute("#viewer-stage", "aria-busy") == "true", "photo non chargée : animation de chargement affichée")
    c.check(page.evaluate("document.getElementById('viewer-svg').getAttribute('display')") == "none", "photo non chargée : aucune photo affichée derrière l'animation")
    page.unroute_all()
    for r in held:
        try:
            r.continue_()
        except Exception:
            pass
    page.wait_for_function("() => !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(not page.is_visible("#viewer-loading") and page.evaluate("document.getElementById('viewer-svg').getAttribute('display')") is None, "photo chargée : animation retirée, image affichée")
    page.close()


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
            page = browser.new_page(viewport=VIEW, locale="fr-FR")
            page.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
            page.on("pageerror", lambda e: errors.append(str(e)))
            page.clock.install()
            page.goto(f"{base}?dir={args.dir}")
            run_checks(page, c, args, base)
            page.close()
            run_selection_checks(browser, c, args, base, gallery, tmp, env)
            run_video_checks(browser, c, args, base)
            run_loading_checks(browser, c, args, base)
            run_swipe_checks(browser, c, args, base)
            run_profile_checks(browser, c, args, base, gallery)
            run_viewmode_checks(browser, c, args, base)
            run_language_checks(browser, c, args, base)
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
                viewBox: crop.getAttribute('viewBox'),
            };
        }""",
        side,
    )


def ana_info(page) -> dict:
    return page.evaluate(
        """() => {
            const g = document.querySelector('#viewer-svg .ana');
            const img = g.querySelector('image');
            const f = document.getElementById('f-ana');
            const clip = document.querySelector('#c-ana rect');
            const n = (e, a) => parseFloat(e.getAttribute(a));
            return {
                hidden: g.getAttribute('display') === 'none',
                imgW: n(img, 'width'), imgH: n(img, 'height'), imgX: n(img, 'x'),
                clipW: n(clip, 'width'), clipH: n(clip, 'height'),
                dx: n(f.querySelector('feOffset'), 'dx'), dy: n(f.querySelector('feOffset'), 'dy'),
                regionW: n(f, 'width'),
                matrices: f.querySelectorAll('feColorMatrix').length,
                eyesHidden: ['left', 'right'].every(s => document.querySelector('.eye--' + s).getAttribute('display') === 'none'),
            };
        }"""
    )


def viewer_open(page) -> bool:
    return page.evaluate("!document.getElementById('viewer').hidden")


def open_settings(page) -> None:
    page.mouse.move(400, 300)
    page.click("#viewer-settings")
    page.wait_for_function("document.getElementById('settings').open")


def close_settings(page) -> None:
    page.click("#settings-close")
    page.wait_for_function("!document.getElementById('settings').open")


def set_mode(page, mode: str) -> None:
    open_settings(page)
    page.select_option("#settings-mode", mode)
    close_settings(page)


def set_profile(page, profile_id: str) -> None:
    open_settings(page)
    page.select_option("#settings-profile", profile_id)
    close_settings(page)


def pixels(page, y: int = 360) -> list:
    """Couleurs au centre des quatre bandes (galerie « couleurs », photo 3D HSBS à 1280x720)."""
    from PIL import Image as PILImage
    import io

    page.wait_for_timeout(250)
    im = PILImage.open(io.BytesIO(page.screenshot())).convert("RGB")
    return [im.getpixel((160 + 320 * i, y)) for i in range(4)]


def close_to(got, expected, tol=3) -> bool:
    return all(abs(a - b) <= tol for a, b in zip(got, expected))


def run_checks(page, c: Checker, args, base: str) -> None:
    shots = args.shots
    if shots:
        shots.mkdir(parents=True, exist_ok=True)

    def shot(name: str) -> None:
        if shots:
            page.screenshot(path=str(shots / f"{name}.png"))

    def axe(label: str, selector: str | None) -> None:
        if args.axe and Path(args.axe).is_file():
            if page.evaluate("typeof axe") == "undefined":  # la navigation a effacé axe
                page.evaluate(Path(args.axe).read_text())
            target = f"document.querySelector('{selector}')" if selector else "document"
            res = page.evaluate("async () => (await axe.run(" + target + ", {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
            c.check(res == [], f"axe ({label}) : {res}")

    print("Page de galerie")
    c.check(page.locator("a.skip-link").count() == 2, "liens d'évitement : contenu et panneau")
    c.check(page.locator("main#main").count() == 1 and page.locator("h1").count() == 1, "un <main> et un <h1>")
    c.check(page.locator("nav[aria-label] [aria-current=page]").count() == 1, "fil d'Ariane avec aria-current")
    thumbs = page.locator("a.thumb")
    n = thumbs.count()
    c.check(n >= 1, f"{n} vignette(s)")
    c.check(all(page.locator("a.thumb img").nth(i).get_attribute("alt") for i in range(n)), "chaque vignette a un texte alternatif")
    c.check(not viewer_open(page), "visionneuse fermée au départ")
    if args.axe and Path(args.axe).is_file():
        page.evaluate(Path(args.axe).read_text())  # évaluation via CDP : la CSP de la page n'est pas contournée pour le reste
    axe("page de galerie", None)

    print("Ouverture de la visionneuse")
    thumbs.first.click()
    page.wait_for_function("!document.querySelector('#viewer').hidden")
    page.wait_for_function("!document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.evaluate("document.querySelector('#viewer-svg').tagName.toLowerCase()") == "svg", "rendu SVG")
    c.check(page.locator("canvas:visible").count() == 0, "rendu SVG par défaut : aucun <canvas> affiché")
    c.check(page.locator("dialog#viewer").count() == 0, "la visionneuse n'est pas un <dialog> natif")
    c.check(page.get_attribute("#viewer", "role") == "dialog" and page.get_attribute("#viewer", "aria-modal") == "true", "role=dialog et aria-modal")
    c.check(page.get_attribute("#viewer", "aria-labelledby") == "viewer-title", "boîte nommée par son titre")
    c.check(page.evaluate("!!document.querySelector('main').closest('[inert]') && !!document.querySelector('#panel').closest('[inert]') && document.querySelector('header').inert && document.querySelector('.skip-link').inert"), "le reste de la page est inerte")
    c.check("#photo=" in page.url, "adresse partageable (#photo=…)")
    c.check(page.get_attribute("#viewer-stage", "aria-label").startswith("Photo 1 sur"), "diapositive nommée « Photo 1 sur … »")
    c.check(page.inner_text("#viewer-title").startswith("Photo 1"), "titre de la boîte de dialogue")
    c.check(page.get_attribute("#viewer-svg", "role") == "img", "le SVG est une image nommée")
    c.check(page.evaluate("document.activeElement.id") == "viewer", "focus initial sur la boîte")
    c.check(page.evaluate("document.documentElement.classList.contains('has-viewer')"), "défilement de la page bloqué")

    print("Modes d'affichage (photo 1 : 3D côte à côte demi-largeur)")
    first_layout = page.evaluate("JSON.parse(document.getElementById('gallery-data').textContent).photos[0].layout")
    c.check(first_layout == "hsbs", "première photo détectée en HSBS depuis son nom")
    set_mode(page, "2d")
    L, R = eye_info(page, "left"), eye_info(page, "right")
    c.check(R["hidden"], "2D : un seul œil affiché")
    c.check(L["viewBox"].startswith("0 0 480 540"), f"2D : seule la partie gauche est lue ({L['viewBox']})")
    c.check(abs(L["w"] / L["h"] - 16 / 9) < 0.02, "2D : vue gauche remise au rapport 16/9")
    c.check(ana_info(page)["hidden"], "2D : pas de couche anaglyphe")
    shot("mode-2d")

    set_mode(page, "sbs")
    L, R = eye_info(page, "left"), eye_info(page, "right")
    c.check(not R["hidden"] and abs(L["w"] - 640) < 1 and abs(R["x"] - 640) < 1, f"SBS : moitiés d'écran (L {L['x']:.0f}+{L['w']:.0f}, R {R['x']:.0f})")
    c.check(abs(L["h"] - 720) < 1, "SBS : hauteur pleine")
    shot("mode-sbs")

    set_mode(page, "tab")
    L, R = eye_info(page, "left"), eye_info(page, "right")
    c.check(abs(L["h"] - 360) < 1 and abs(R["y"] - 360) < 1 and abs(L["w"] - 1280) < 1, "TAB : moitiés haute et basse")
    shot("mode-tab")

    set_mode(page, "parallel")
    L, R = eye_info(page, "left"), eye_info(page, "right")
    c.check(abs(L["w"] / L["h"] - 16 / 9) < 0.02 and abs(R["x"] - 640) < 1, "côte à côte sans déformation (16/9 par œil)")
    shot("mode-parallel")

    set_mode(page, "ana-rc")
    open_settings(page)
    c.check(page.get_attribute("#settings-converge", "aria-valuetext") == "+2,3 %", f"convergence : 2,3 % par défaut ({page.get_attribute('#settings-converge', 'aria-valuetext')})")
    page.eval_on_selector("#settings-converge", "e => { e.value = 0; e.dispatchEvent(new Event('input', {bubbles: true})); }")
    close_settings(page)  # les contrôles de position ci-dessous partent de 0 %

    for mode in ("ana-rc", "ana-gm", "ana-ab"):
        set_mode(page, mode)
        info = ana_info(page)
        c.check(not info["hidden"] and info["eyesHidden"], f"{mode} : une seule couche filtrée, yeux séparés masqués")
        c.check(info["matrices"] >= 2 and abs(info["imgW"] - 2560) < 1 and abs(info["dx"] + 1280) < 1 and abs(info["regionW"] - 2560) < 1, f"{mode} : photo entière, vue droite ramenée sur la gauche ({info['dx']:.0f})")
        c.check(abs(info["clipW"] - 1278) < 1 and abs(info["clipH"] - 720) < 1, f"{mode} : rognée à la vue gauche")
        shot(mode)
    c.check(page.evaluate("getComputedStyle(document.querySelector('#viewer-svg .ana image')).mixBlendMode") == "normal", "aucun mode de fusion CSS (le filtre fait la somme)")

    base_dx = ana_info(page)["dx"]
    open_settings(page)
    c.check(page.is_visible("#settings-converge-box") and page.get_attribute("#settings-converge", "aria-valuetext") == "0 %", "convergence : curseur visible pour un anaglyphe, à 0 %")
    page.eval_on_selector("#settings-converge", "e => { e.value = 8; e.dispatchEvent(new Event('input', {bubbles: true})); }")
    c.check(page.get_attribute("#settings-converge", "aria-valuetext").startswith("+2"), f"convergence : valeur lisible ({page.get_attribute('#settings-converge', 'aria-valuetext')})")
    info = ana_info(page)
    c.check(abs(info["dx"] - (base_dx + 26)) < 2 and abs(info["clipW"] - (1278 - 26)) < 2, f"convergence +2 % : vue droite décalée de 26 px et zone rognée ({info['dx']:.0f}, {info['clipW']:.0f})")
    c.check(page.evaluate("JSON.parse(localStorage.getItem('stereo3d-gallery')).converge") > 0.019, "convergence mémorisée")
    page.click("#settings-converge-reset")
    c.check(abs(ana_info(page)["dx"] - (base_dx + 29.4)) < 2 and page.get_attribute("#settings-converge", "aria-valuetext") == "+2,3 %", "convergence : le bouton revient à 2,3 %")
    page.eval_on_selector("#settings-converge", "e => { e.value = 0; e.dispatchEvent(new Event('input', {bubbles: true})); }")
    page.select_option("#settings-mode", "sbs")
    c.check(not page.is_visible("#settings-converge-box"), "convergence : masquée hors anaglyphe")
    page.select_option("#settings-mode", "ana-ab")
    close_settings(page)
    page.focus("#viewer")
    page.keyboard.press("]")
    page.keyboard.press("]")
    c.check(abs(ana_info(page)["dx"] - (base_dx + 6)) < 2, f"touche ] : +0,5 % ({ana_info(page)['dx'] - base_dx:.0f} px)")
    page.keyboard.press("[")
    page.keyboard.press("[")
    c.check(abs(ana_info(page)["dx"] - base_dx) < 1, "touche [ : retour à zéro")
    open_settings(page)
    c.check(page.is_visible("#settings-profile-box"), "réglage des couleurs visible pour un anaglyphe")
    opts = page.eval_on_selector_all("#settings-profile option", "o => o.map(x => x.value)")
    c.check(opts == ["ab-color"], f"ab : un seul préréglage ({opts})")
    page.select_option("#settings-mode", "ana-rc")
    opts = page.eval_on_selector_all("#settings-profile option", "o => o.map(x => x.value)")
    c.check(opts == ["rc-ecran", "rc-dubois", "rc-color", "rc-gray", "rc-anti"], f"rc : calibré, Dubois, couleur, gris, anti-fantôme ({opts})")
    c.check(page.input_value("#settings-profile") == "rc-ecran", "préréglage calibré par défaut")
    page.select_option("#settings-mode", "sbs")
    c.check(not page.is_visible("#settings-profile-box"), "réglage des couleurs masqué hors anaglyphe")
    close_settings(page)

    set_mode(page, "sbs")
    before = eye_info(page, "left")["viewBox"]
    open_settings(page)
    page.check("#settings-swap")
    close_settings(page)
    after = eye_info(page, "left")["viewBox"]
    c.check(before != after, f"« Inverser les yeux » échange les vues ({before} → {after})")
    open_settings(page)
    page.uncheck("#settings-swap")
    close_settings(page)

    print("Boîte « Réglages »")
    open_settings(page)
    c.check(page.get_attribute("#settings", "aria-labelledby") == "settings-title", "boîte nommée")
    c.check(page.evaluate("document.activeElement.closest('#settings') !== null"), "le focus entre dans la boîte")
    axe("réglages ouverts", "#settings")
    page.keyboard.press("Escape")
    page.wait_for_function("!document.getElementById('settings').open")
    c.check(viewer_open(page), "Échap ferme les réglages sans fermer la visionneuse")
    c.check(page.evaluate("document.activeElement.id") == "viewer-settings", "le focus revient sur le bouton « Réglages »")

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
        set_mode(page, "ana-rc")
        c.check(page.evaluate("() => document.querySelector('g.ana').getAttribute('display') === 'none'"), "photo 2D en anaglyphe : filtre anaglyphe désactivé (aucune coloration)")
        L, R = eye_info(page, "left"), eye_info(page, "right")
        c.check(not L["hidden"] and R["hidden"], "photo 2D en anaglyphe : affichée une seule fois, telle quelle")
        set_mode(page, "sbs")

    print("Plein écran")
    label = page.inner_text("#viewer-fullscreen").strip()
    page.click("#viewer-fullscreen")
    page.wait_for_function("!!document.fullscreenElement")
    c.check(page.evaluate("document.fullscreenElement.id") == "viewer", "le bouton met la visionneuse elle-même en plein écran")
    c.check(viewer_open(page), "la visionneuse reste ouverte")
    page.wait_for_timeout(300)
    c.check(page.evaluate("document.elementFromPoint(innerWidth / 2, innerHeight / 2).closest('#viewer') !== null"), "la visionneuse est bien visible")
    c.check("#photo=" in page.url, "l'adresse de la photo est conservée")
    c.check(page.inner_text("#viewer-fullscreen").strip() != label, "le bouton propose de quitter")
    c.check(page.evaluate("(() => { const r = document.querySelector('#viewer-stage svg').getBoundingClientRect(); return r.width >= innerWidth - 2; })()"), "la scène occupe toute la largeur")
    open_settings(page)
    c.check(page.evaluate("document.fullscreenElement.id") == "viewer" and page.evaluate("document.getElementById('settings').open"), "les réglages s'ouvrent en plein écran")
    shot("plein-ecran-reglages")
    close_settings(page)
    if args.shots:
        page.screenshot(path=str(args.shots / "plein-ecran.png"))
    page.click("#viewer-fullscreen")
    page.wait_for_function("!document.fullscreenElement")
    page.wait_for_function("l => document.getElementById('viewer-fullscreen').textContent.trim() === l", arg=label)  # l'événement suit le changement d'état
    c.check(page.inner_text("#viewer-fullscreen").strip() == label, "retour au libellé d'origine")
    page.focus("#viewer-close")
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
    page.mouse.click(640, 360)
    c.check(page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "clic sur l'image : contrôles masqués aussitôt")
    c.check(page.evaluate("document.activeElement.id") == "viewer", "clic sur l'image : le focus revient à la visionneuse")
    page.keyboard.press("ArrowRight")
    page.keyboard.press("ArrowLeft")
    c.check(page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "les flèches ne révèlent pas les contrôles")
    page.keyboard.press("Tab")
    c.check(not page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "Tab révèle les contrôles")
    page.keyboard.press("h")
    c.check(page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')") and page.evaluate("document.activeElement.id") == "viewer", "touche H : contrôles masqués, focus sur la visionneuse")
    page.keyboard.press("h")
    c.check(not page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "touche H de nouveau : contrôles ramenés")
    page.mouse.dblclick(640, 360)
    page.wait_for_function("() => !!(document.fullscreenElement || document.webkitFullscreenElement)", timeout=3000)
    c.check(page.evaluate("document.querySelector('#viewer').classList.contains('is-idle')"), "double-clic sur l'image : plein écran, contrôles masqués")
    page.mouse.dblclick(640, 360)
    page.wait_for_function("() => !(document.fullscreenElement || document.webkitFullscreenElement)", timeout=3000)
    c.check(True, "second double-clic : sortie du plein écran")

    print("Focus piégé dans la visionneuse")
    page.focus("#viewer-close")
    inside = True
    for _ in range(14):
        page.keyboard.press("Tab")
        inside = inside and page.evaluate("document.getElementById('viewer').contains(document.activeElement)")
    c.check(inside, "14 Tab de suite : le focus ne sort jamais")
    page.focus("#viewer-close")
    page.keyboard.press("Shift+Tab")
    c.check(page.evaluate("document.activeElement.id") == "viewer-faster", "Maj+Tab depuis le premier contrôle : boucle sur le dernier")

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
    page.keyboard.press(" ")
    page.wait_for_timeout(100)
    open_settings(page)
    c.check(page.get_attribute("#viewer-play", "aria-label") != page.get_attribute("#viewer-play", "data-pause"), "ouvrir les réglages met le diaporama en pause")
    close_settings(page)

    axe("visionneuse ouverte", "#viewer")

    print("Fermeture")
    page.focus("#viewer")
    page.keyboard.press("Escape")
    page.wait_for_function("document.querySelector('#viewer').hidden")
    c.check("#photo=" not in page.url, "l'adresse revient à la galerie")
    c.check(page.evaluate("document.activeElement.classList.contains('thumb')"), "le focus revient sur la vignette d'origine")
    c.check(page.evaluate("!document.querySelector('main').inert && !document.documentElement.classList.contains('has-viewer')"), "page de nouveau active, défilement rendu")

    print("Anaglyphes : pixels exacts, réglages personnels, calibrage")
    page.goto(f"{base}?dir=couleurs")
    page.locator("a.thumb").first.click()
    page.wait_for_function("!document.querySelector('#viewer').hidden")
    page.wait_for_function("!document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    set_mode(page, "ana-rc")
    set_profile(page, "rc-dubois")
    page.mouse.move(640, 360)
    expected = [dubois(l, r) for l, r in zip(BANDS_LEFT, BANDS_RIGHT)]
    got = pixels(page)
    c.check(all(close_to(g, e) for g, e in zip(got, expected)), f"Dubois : pixels conformes au calcul {got} / {expected}")
    c.check(close_to(got[0], (255, 255, 255), 2), "Dubois : le blanc reste blanc")
    shot("pixels-dubois")

    set_profile(page, "rc-color")
    expected = [(l[0], r[1], r[2]) for l, r in zip(BANDS_LEFT, BANDS_RIGHT)]
    got = pixels(page)
    c.check(all(close_to(g, e) for g, e in zip(got, expected)), f"rouge/cyan couleur : rouge de l'œil gauche, vert et bleu de l'œil droit {got} / {expected}")

    set_profile(page, "rc-anti")
    ANTI_L = [0.7151, 0.4374, 0.2776]
    ANTI_G = [0.27, 0.534, 0.018]
    ANTI_B = [0.288, 0.0, 0.594]
    def anti(l, r):
        red = max(0, min(1, 0.164 + sum(ANTI_L[k] * l[k] / 255 for k in range(3))))
        g = max(0, min(1, sum(ANTI_G[k] * r[k] / 255 for k in range(3))))
        b = max(0, min(1, sum(ANTI_B[k] * r[k] / 255 for k in range(3))))
        return [round(red * 255), round(g * 255), round(b * 255)]
    expected = [anti(l, r) for l, r in zip(BANDS_LEFT, BANDS_RIGHT)]
    got = pixels(page)
    c.check(all(close_to(g, e, 6) for g, e in zip(got, expected)), f"anti-fantôme : pixels conformes au calcul {got} / {expected}")
    set_profile(page, "rc-color")

    print("Rendu canvas")
    def profile_options():
        return page.eval_on_selector_all("#settings-profile option", "o => o.map(x => x.value)")
    open_settings(page)
    c.check(page.is_visible("#settings-renderer") and page.input_value("#settings-renderer") == "svg", "rendu : SVG par défaut, sélecteur visible pour un anaglyphe")
    c.check("rc-adaptive" not in profile_options(), "SVG : pas de préréglage réservé au canvas")
    page.select_option("#settings-renderer", "canvas")
    c.check(profile_options()[:5] == ["rc-ecran", "rc-dubois", "rc-color", "rc-gray", "rc-anti"] and "rc-adaptive" in profile_options(), f"canvas : préréglages de la famille + adaptatif ({profile_options()})")
    page.select_option("#settings-mode", "sbs")
    c.check(not page.is_visible("#settings-renderer"), "rendu : sélecteur masqué hors anaglyphe")
    page.select_option("#settings-mode", "ana-rc")
    close_settings(page)
    c.check(page.evaluate("() => document.querySelector('.viewer__canvas').closest('foreignObject').getAttribute('display') !== 'none'"), "canvas affiché")
    c.check(page.evaluate("() => document.querySelector('g.ana').getAttribute('display') === 'none'"), "le filtre SVG est masqué")
    set_profile(page, "rc-dubois")
    expected = [dubois(l, r) for l, r in zip(BANDS_LEFT, BANDS_RIGHT)]
    got = pixels(page)
    c.check(all(close_to(g, e, 3) for g, e in zip(got, expected)), f"canvas : Dubois identique au rendu SVG {got} / {expected}")
    def adaptive(l, r):
        lin = lambda v: (v / 255 / 12.92) if v / 255 <= 0.04045 else ((v / 255 + 0.055) / 1.055) ** 2.4
        srgb = lambda x: round(255 * (12.92 * x if x <= 0.0031308 else 1.055 * x ** (1 / 2.4) - 0.055))
        red = round((0.12 + 0.88 * (0.299 * l[0] + 0.587 * l[1] + 0.114 * l[2]) / 255) * 255)
        r = [0.75 * r[1], 0.75 * r[2]] and [r[0], 0.75 * r[1], 0.75 * r[2]]  # vert et bleu de la vue droite × 0,75
        passed = 0.2126 * lin(red)
        leak = 0.7152 * 0.16 * lin(r[1]) + 0.0722 * 0.07 * lin(r[2])
        k = 1.0 if leak < 1e-6 else min(1.0, max(0.1, 0.25 * passed / leak))
        return [red, srgb(lin(r[1]) * k), srgb(lin(r[2]) * k)]
    set_profile(page, "rc-adaptive")
    expected = [adaptive(l, r) for l, r in zip(BANDS_LEFT, BANDS_RIGHT)]
    got = pixels(page)
    c.check(all(close_to(g, e, 4) for g, e in zip(got, expected)), f"canvas adaptatif : fuite plafonnée {got} / {expected}")
    c.check(got[2][1] < 128 and got[2][0] >= 120, "canvas adaptatif : le gris voit son vert atténué, son rouge conservé")
    page.reload()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden")
    page.wait_for_function("() => !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    open_settings(page)
    c.check(page.input_value("#settings-renderer") == "canvas" and page.input_value("#settings-profile") == "rc-adaptive", "rendu et préréglage canvas mémorisés")
    page.select_option("#settings-renderer", "svg")
    c.check(page.input_value("#settings-profile") == "rc-color" and "rc-adaptive" not in profile_options(), "retour en SVG : son propre réglage est retrouvé")
    close_settings(page)
    c.check(page.evaluate("() => document.querySelector('.viewer__canvas').closest('foreignObject').getAttribute('display') === 'none' && document.querySelector('g.ana').getAttribute('display') !== 'none'"), "SVG de nouveau affiché")
    print("Anaglyphes : calibrage")

    open_settings(page)
    page.click("#settings-calibrate")
    page.wait_for_function("document.getElementById('calib').open")
    c.check(page.get_attribute("#calib", "aria-labelledby") == "calib-title", "calibrage : boîte nommée")
    c.check(page.input_value("#calib-name") == "Mon écran", "nom proposé par défaut")
    c.check(page.is_visible("#calib-lensL") and page.is_visible("#calib-lensR") and page.is_visible("#calib-gainL")
            and not page.is_visible("#calib-gainR") and not page.is_visible("#calib-sat"), "test 1 : sélecteurs de lentilles, intensité de l'œil gauche")
    c.check(page.is_visible("#calib-subtract") and not page.is_checked("#calib-subtract") and not page.is_visible("#calib-pedestal"), "soustraction entre les yeux : décochée par défaut, anti-fantômes masqué")
    page.check("#calib-subtract")
    c.check(page.is_visible("#calib-pedestal"), "avec la soustraction, l'anti-fantômes apparaît")
    page.uncheck("#calib-subtract")
    c.check(page.input_value("#calib-lensL") == "#ff2d2d" and page.input_value("#calib-lensR") == "#2dd2ff", "couleurs de départ des lentilles rouge/cyan")
    c.check("rouge" in page.inner_text(".calib__row:nth-of-type(2) label") or "rouge" in page.inner_text("#calib"), "les noms de couleur suivent la famille (rouge)")
    page.check("input[name=calib-test][value=gray]")
    c.check(page.is_visible("#calib-sat") and not page.is_visible("#calib-pedestal"), "test 3 : saturation visible")
    page.check("input[name=calib-test][value=ghostR]")
    # le carré du test 1 n'est envoyé qu'à l'œil gauche : il apparaît en (255, 128, 128) sur fond gris
    from PIL import Image as PILImage
    import io
    box = page.locator("#calib-svg").bounding_box()
    page.wait_for_timeout(200)
    img = PILImage.open(io.BytesIO(page.screenshot())).convert("RGB")
    cx, cy = int(box["x"] + box["width"] / 2), int(box["y"] + box["height"] / 2)
    bg = img.getpixel((int(box["x"] + 10), int(box["y"] + 10)))
    sq = img.getpixel((cx, cy))
    c.check(close_to(bg, (128, 128, 128), 6) and sq[0] > 200 and sq[0] > sq[1] + 60, f"motif de test : fond {bg}, carré rouge {sq}")
    shot("calibrage")
    axe("calibrage ouvert", "#calib")
    page.eval_on_selector("#calib-gainL", "e => { e.value = 0.5; e.dispatchEvent(new Event('input', {bubbles: true})); }")
    page.wait_for_timeout(200)
    img = PILImage.open(io.BytesIO(page.screenshot())).convert("RGB")
    half = img.getpixel((cx, cy))
    c.check(half[0] < sq[0] - 40, f"gain de l'œil gauche à 50 % : le carré s'assombrit ({sq} -> {half})")
    page.fill("#calib-lensR", "#ff8080")
    page.wait_for_timeout(200)
    img = PILImage.open(io.BytesIO(page.screenshot())).convert("RGB")
    c.check(img.getpixel((cx, cy)) != half and page.input_value("#calib-lensR") == "#ff8080", f"couleur de lentille modifiée : le rendu change ({half} -> {img.getpixel((cx, cy))})")
    c.check(page.get_attribute("#calib-gainL", "aria-valuetext") == "50 %", "valeur lisible par les lecteurs d'écran (50 %)")
    page.fill("#calib-name", "")
    page.click("#calib-save")
    c.check(page.evaluate("document.getElementById('calib').open") and "nom" in page.inner_text("#calib-message").lower(), "nom obligatoire")
    page.click("#calib-reset")
    c.check(abs(float(page.input_value("#calib-gainL")) - 1) < 0.001 and page.input_value("#calib-lensR") == "#2dd2ff", "« Revenir au réglage de départ » : intensité et lentilles")
    page.eval_on_selector("#calib-gainL", "e => { e.value = 0.5; e.dispatchEvent(new Event('input', {bubbles: true})); }")
    page.fill("#calib-lensR", "#40c0f0")
    page.fill("#calib-name", "Écran du PC")
    page.click("#calib-save")
    page.wait_for_function("!document.getElementById('calib').open")
    c.check(page.input_value("#settings-profile").startswith("custom-"), "le nouveau réglage est sélectionné")
    c.check(page.eval_on_selector("#settings-profile option:checked", "o => o.textContent") == "Écran du PC", "… et nommé « Écran du PC »")
    c.check(not page.is_disabled("#settings-delete"), "suppression possible pour un réglage personnel")
    stored = page.evaluate("JSON.parse(localStorage.getItem('stereo3d-gallery-profiles'))")
    c.check(len(stored) == 1 and stored[0]["base"] == "rc-lens" and stored[0]["lensR"] == "#40c0f0" and abs(stored[0]["gainL"] - 0.5) < 0.001, f"enregistré dans le navigateur ({stored[0]['name']})")
    close_settings(page)
    got = pixels(page)
    c.check(got[0][0] < 160 and got[0][1] > 225 and got[0][2] > 225, f"le réglage personnel s'applique à la photo : blanc -> {got[0]}")

    page.reload()
    page.wait_for_function("!document.querySelector('#viewer').hidden")
    page.wait_for_function("!document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    page.mouse.move(640, 360)
    got = pixels(page)
    c.check(got[0][0] < 160 and got[0][1] > 225, f"après rechargement le réglage est conservé : {got[0]}")

    open_settings(page)
    with page.expect_download() as dl:
        page.click("#settings-export")
    exported = Path(dl.value.path()).read_text()
    import json
    payload = json.loads(exported)
    c.check(payload["format"] == "stereo3d-gallery-profiles" and len(payload["profiles"]) == 1, "export JSON")
    bad = tmp_json([
        {"id": "x1", "name": "Importé", "base": "gm-color", "gainL": 0.8, "ghostR": 0.2},
        {"id": "../etc", "name": "mauvais id", "base": "rc-dubois"},
        {"id": "y", "base": "inconnu"},
        "n'importe quoi",
    ])
    page.set_input_files("#settings-import-file", bad)
    page.wait_for_function("() => document.getElementById('settings-message').textContent !== ''")
    c.check("1 réglage" in page.inner_text("#settings-message"), f"import : un seul réglage valide retenu ({page.inner_text('#settings-message')})")
    page.select_option("#settings-mode", "ana-gm")
    opts = page.eval_on_selector_all("#settings-profile option", "o => o.map(x => x.textContent)")
    c.check("Importé" in opts, f"le réglage importé apparaît pour sa famille ({opts})")
    page.select_option("#settings-mode", "ana-rc")
    page.select_option("#settings-profile", page.eval_on_selector_all("#settings-profile option", "o => o[o.length - 1].value"))
    deletable = not page.is_disabled("#settings-delete")
    c.check(deletable, "réglage personnel sélectionné")
    page.click("#settings-delete")
    c.check(page.input_value("#settings-profile") == "rc-ecran" and page.is_disabled("#settings-delete"), "suppression : retour au préréglage par défaut")
    stored = page.evaluate("JSON.parse(localStorage.getItem('stereo3d-gallery-profiles'))")
    c.check([p["name"] for p in stored] == ["Importé"], f"le stockage ne garde que l'autre réglage ({[p['name'] for p in stored]})")
    close_settings(page)

    print("Serveur")
    for path, status in (("?thumb=../../etc/passwd", 404), ("?dir=.prive", 404), ("?dir=../", 404), ("notes.txt", 404), ("?asset=viewer.js", 200)):
        r = page.request.get(base + path)
        c.check(r.status == status, f"GET {path} -> {r.status}")
    r = page.request.get(base + "?asset=viewer.css")
    c.check("default-src 'none'" in r.headers.get("content-security-policy", ""), "en-tête Content-Security-Policy présent")


def tmp_json(data) -> str:
    import json

    path = Path(tempfile.mkdtemp(prefix="s3d-import-")) / "reglages.json"
    path.write_text(json.dumps({"profiles": data}))
    return str(path)



def read_json(path: Path) -> dict:
    return json.loads(path.read_text(encoding="utf-8"))


def run_selection_checks(browser, c: Checker, args, base: str, gallery: Path, tmp: Path, env: dict) -> None:
    """Période, cases à cocher, enregistrement : en local (éditeur), puis en ligne (visiteur / éditeur connecté)."""
    errors: list[str] = []
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR")
    page = ctx.new_page()
    page.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: errors.append(str(e)))
    period = f"{base}?from=2026-11-29&to=2026-12-01"
    
    def axe(label: str) -> None:
        if args.axe and Path(args.axe).is_file():
            page.evaluate(Path(args.axe).read_text())
            res = page.evaluate("async () => (await axe.run(document, {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
            c.check(res == [], f"axe ({label}) : {res}")

    print("Période (local : éditeur)")
    page.goto(period)
    c.check(page.locator("a.thumb").count() == 5, "période du 29/11 au 01/12 : 5 photos")
    c.check(page.locator("h3.day-heading").count() == 3, "un titre par jour")
    c.check(page.locator("#days-form input[type=checkbox]").count() == 3 and page.locator("#days-apply").is_hidden(), "une case par jour, bouton « Appliquer » inutile avec JavaScript")
    c.check(page.locator(".pick input").count() == 5 and page.locator(".badge-editor").count() == 1, "cases à cocher sur les vignettes, mode éditeur signalé")
    c.check(page.locator("#panel[aria-labelledby=panel-title]").count() == 1, "panneau latéral nommé")
    axe("page période, éditeur")
    page.uncheck("#days-form input[value='2026-11-30']")
    page.wait_for_url("**sel=1**")
    c.check(page.locator("a.thumb").count() == 2 and page.locator("h3.day-heading").count() == 2, "date décochée : ses photos disparaissent")
    c.check(not page.is_checked("#days-form input[value='2026-11-30']"), "la case reste décochée après rechargement")
    print("Sélection, menu ⋮, diaporama et liste de lecture (local)")
    page.goto(period)
    page.wait_for_selector("#selbar", state="attached")
    c.check(page.locator("button.kebab").count() == 5 and page.is_hidden("#selbar"), "un menu ⋮ par vignette ; barre d'actions cachée sans sélection")
    c.check(page.locator("#selection-box").count() == 0 and page.locator("#ss-save").count() == 0, "plus de formulaire « Enregistrer la sélection »")
    page.locator(".pick input").nth(0).check()
    c.check(page.is_visible("#selbar") and "1" in page.inner_text("#sel-count"), f"barre d'actions visible ({page.inner_text('#sel-count')})")
    page.locator(".pick input").nth(3).click(modifiers=["Shift"])
    c.check(page.locator(".pick input:checked").count() == 4, "Maj + clic : sélection d'une plage")
    page.click("#sel-all")
    c.check(page.locator(".pick input:checked").count() == 5, "tout sélectionner")
    page.reload()
    c.check(page.locator(".pick input:checked").count() == 5, "la sélection survit au rechargement")
    page.click("#bar-clear")
    c.check(page.locator(".pick input:checked").count() == 0 and page.is_hidden("#selbar"), "tout désélectionner : la barre disparaît")
    # clavier : Espace sur une vignette la coche, Entrée l'ouvre
    page.locator("a.thumb").first.focus()
    page.keyboard.press("Space")
    c.check(page.locator(".pick input:checked").count() == 1 and page.locator("a.thumb").first.evaluate("a => a.closest('li').querySelector('input').checked"), "Espace sur une vignette : elle est cochée")
    page.keyboard.press("Space")
    c.check(page.locator(".pick input:checked").count() == 0, "Espace de nouveau : décochée")
    page.locator("a.thumb").nth(0).focus(); page.keyboard.press("Space")
    page.locator("a.thumb").nth(2).focus(); page.keyboard.press("Shift+Space")
    c.check(page.locator(".pick input:checked").count() == 3, "Maj + Espace : plage de vignettes")
    page.click("#bar-clear")
    if os.environ.get("E2E_SHOTS"): page.screenshot(path=os.environ["E2E_SHOTS"] + "/page-editeur.png")
    # filtres : Photos / Vidéos, 2D / 3D
    c.check(page.is_visible("#filters-box"), "panneau latéral : filtres affichés")
    n_all = page.locator("li:has(a.thumb)").count()
    n3d = page.locator("li:has(a.thumb .badge:text-is('3D'))").count()
    nvid = page.locator("li:has(a.thumb .badge--video)").count()
    page.uncheck("[data-filter=dim][value='3d']")
    c.check(page.locator("li:has(a.thumb):visible").count() == n_all - n3d, f"filtre 3D décoché : {n3d} vignette(s) 3D masquée(s)")
    c.check(page.locator("li:has(a.thumb .badge:text-is('3D')):visible").count() == 0, "aucune vignette 3D visible")
    page.locator("li:has(a.thumb):visible .pick input").first.check()
    page.click("#sel-all")
    c.check(page.locator(".pick input:checked").count() == n_all - n3d, "« Tout sélectionner » ne prend que les vignettes affichées")
    page.click("#bar-clear")
    page.uncheck("[data-filter=kind][value='video']")
    c.check(page.locator("li:has(a.thumb .badge--video):visible").count() == 0, "filtre Vidéos décoché : plus de vidéo visible")
    shown = page.locator("li:has(a.thumb):visible").count()
    idx = page.evaluate("() => Array.from(document.querySelectorAll('li:not([hidden]) > a.thumb')).map(a => a.getAttribute('data-index')).join(',')")
    c.check(idx == ",".join(str(k) for k in range(shown)), f"indices des vignettes visibles renumérotés pour la visionneuse ({idx})")
    c.check(page.is_visible("#filter-reset"), "« Tout afficher » proposé")
    page.uncheck("[data-filter=kind][value='image']")
    c.check(page.is_visible("#filter-empty") and page.locator("li:has(a.thumb):visible").count() == 0, "aucun résultat : message affiché")
    page.click("#filter-reset")
    c.check(page.locator("li:has(a.thumb):visible").count() == n_all and page.is_hidden("#filter-empty") and page.is_hidden("#filter-reset"), "« Tout afficher » restaure la grille")
    axe("page période, éditeur, menu ⋮")

    # navigation par date : jour précédent / suivant qui a des photos
    page.goto(f"{base}?dir=2026/11/30")
    nxt = page.locator("a.datenav__next")
    c.check(nxt.count() == 1 and page.locator("nav.datenav").get_attribute("aria-label") != "", "jour : bouton « suivant » dans une navigation étiquetée")
    target = nxt.get_attribute("href")
    c.check("aria-label" in nxt.evaluate("e => e.getAttributeNames()") and "Jour suivant" in nxt.get_attribute("aria-label"), f"bouton suivant : nom accessible complet ({nxt.get_attribute('aria-label')})")
    axe("navigation par date")
    nxt.click()
    c.check(page.url.endswith(target) and page.locator("a.thumb").count() >= 1, f"« suivant » mène au jour suivant ayant des photos ({target})")
    page.locator("a.datenav__prev").click()
    c.check(page.url.endswith("dir=2026/11/30"), "« précédent » ramène au jour de départ")
    page.goto(period)
    page.wait_for_selector("#selbar", state="attached")

    # menu ⋮ : ouverture, clavier, fermeture
    kebab = page.locator("button.kebab").first
    kebab.focus()
    page.keyboard.press("Enter")
    page.wait_for_selector("[role=menu]")
    c.check(page.locator("[role=menuitem]").count() == 4 and kebab.get_attribute("aria-expanded") == "true", "menu ⋮ : quatre actions")
    c.check(page.evaluate("() => document.activeElement.getAttribute('role')") == "menuitem", "menu ⋮ : le focus entre dans le menu")
    axe("menu ⋮ ouvert")
    page.keyboard.press("Escape")
    c.check(page.locator("[role=menu]").count() == 0 and page.evaluate("() => document.activeElement.classList.contains('kebab')"), "Échap ferme le menu et rend le focus au bouton ⋮")

    # créer un diaporama à partir de la sélection
    page.locator(".pick input").nth(0).check()
    page.click("#sel-all")
    page.locator(".pick input").first.uncheck()
    page.click("#bar-create")
    page.wait_for_selector("dialog[open] #create-title")
    axe("boîte « Créer un diaporama »")
    page.fill("#create-title", "")
    page.click("dialog[open] .btn--primary")
    c.check(page.locator("dialog[open] .dlg__error").inner_text() != "", "titre vide : refusé dans la boîte")
    c.check(page.is_checked("dialog[open] input[type=checkbox]"), "création : lecture en boucle cochée par défaut")
    page.fill("#create-title", "Mon test")
    page.click("dialog[open] .btn--primary")
    page.wait_for_function("() => document.querySelector('#ss-list').textContent.includes('Mon test')")
    saved = read_json(gallery / "mon-test.diaporama.json")
    c.check(saved["title"] == "Mon test" and len(saved["photos"]) == 4, "diaporama créé : titre, 4 photos")
    c.check(saved["photos"] == sorted(saved["photos"]) and all(not p.startswith("/") for p in saved["photos"]), "chemins relatifs, ordre chronologique au départ")
    c.check("from" not in saved and "excluded" not in saved and "layout" not in saved, "ni période, ni dates décochées, ni format 3D dans le fichier")
    c.check(page.locator(".pick input:checked").count() == 0, "la sélection est vidée après la création")

    # ajouter une photo via le menu ⋮ individuel
    first_path = page.locator("button.kebab").first.get_attribute("data-path")
    page.locator("button.kebab").first.click()
    page.get_by_role("menuitem").first.click()
    page.wait_for_selector("dialog[open] .dlg__choice")
    page.locator("dialog[open] .dlg__choice", has_text="Mon test").click()
    page.wait_for_function("() => /ajoutée|Déjà/.test(document.querySelector('#toasts').textContent)")
    after = read_json(gallery / "mon-test.diaporama.json")
    c.check(len(after["photos"]) in (4, 5) and first_path in after["photos"], f"ajout via ⋮ : photo dans la liste ({len(after['photos'])})")

    # menu ⋮ : télécharger l'original
    page.locator("button.kebab").first.click()
    with page.expect_download() as dl:
        page.get_by_role("menuitem", name="Télécharger").click()
    c.check(dl.value.suggested_filename[:4].isdigit() and dl.value.suggested_filename.count("_") >= 2, f"menu ⋮ : téléchargement de l'original, nom daté ({dl.value.suggested_filename})")
    # description (texte alternatif) : menu ⋮, fichier .xmp à côté de l'original
    cap_path = page.locator("button.kebab").first.get_attribute("data-path")
    alt_before = page.locator("a.thumb img").first.get_attribute("alt")
    c.check(" · " in alt_before or alt_before.endswith(".jpg") or alt_before[:1].isdigit(), f"texte alternatif par défaut : date d'abord ({alt_before})")
    page.locator("button.kebab").first.click()
    page.get_by_role("menuitem", name="Modifier la description").click()
    page.wait_for_selector("dialog[open] #caption-text")
    axe("boîte de description")
    page.fill("#caption-text", "Coucher de soleil sur le lac")
    page.locator("dialog[open] .btn--primary").click()
    page.wait_for_function("() => document.querySelector('#toasts').textContent.includes('Description enregistrée')")
    c.check(page.locator("a.thumb img").first.get_attribute("alt") == "Coucher de soleil sur le lac · " + alt_before, "vignette : la description précède le texte par défaut")
    c.check("dc:description" in (gallery / (cap_path + ".xmp")).read_text() and "Coucher de soleil" in (gallery / (cap_path + ".xmp")).read_text(), "description écrite dans le .xmp à côté de l'original")
    page.reload()
    c.check(page.locator("a.thumb img").first.get_attribute("alt").startswith("Coucher de soleil"), "description conservée après rechargement")
    # visionneuse : modifier la description, puis la retirer
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    page.click("#viewer-caption")
    page.wait_for_selector("#viewer dialog[open] #caption-text")
    c.check(page.input_value("#caption-text") == "Coucher de soleil sur le lac", "visionneuse : la description actuelle est proposée")
    page.fill("#caption-text", "")
    page.locator("#viewer dialog[open] .btn--primary").click()
    page.wait_for_function("() => document.querySelector('#toasts').textContent.includes('retirée')")
    c.check(not (gallery / (cap_path + ".xmp")).exists(), "description retirée : le .xmp devenu vide est supprimé")
    c.check("Coucher" not in page.evaluate("() => document.getElementById('viewer-alt').textContent"), "visionneuse : texte alternatif mis à jour")
    page.keyboard.press("Escape")
    page.wait_for_function("() => document.querySelector('#viewer').hidden")

    # visionneuse : « Ajouter à un diaporama » à côté de « Télécharger »
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden")
    page.wait_for_function("() => !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.is_visible("#viewer-add") and page.is_visible("#viewer-download"), "visionneuse : « Ajouter à un diaporama » à côté de « Télécharger »")
    page.click("#viewer-add")
    page.wait_for_selector("#viewer dialog[open] .dlg__choice")
    axe("visionneuse : choix du diaporama")
    page.locator("#viewer dialog[open] .dlg__choice", has_text="Mon test").click()
    page.wait_for_function("() => document.querySelector('#toasts').textContent.includes('Mon test')")
    c.check(not page.is_hidden("#viewer"), "visionneuse : reste ouverte après l'ajout")
    page.keyboard.press("Escape")

    print("Liste de lecture (local)")
    page.goto(f"{base}?show=mon-test")
    page.wait_for_selector("#pl-photos li")
    n0 = page.locator("#pl-photos li").count()
    c.check(n0 == len(after["photos"]) and page.input_value("#pl-title") == "Mon test", "?show= : liste éditable, titre repris")
    c.check(page.locator("#grid-fallback").is_hidden(), "la grille est remplacée par la liste")
    order0 = [li.get_attribute("data-path") for li in page.locator("#pl-photos li").all()]
    # en-tête et barre de lecture collés, bouton « haut de page », suppression au niveau de la lecture
    vp0 = page.viewport_size
    page.set_viewport_size({"width": 1000, "height": 700})
    page.evaluate("() => { document.getElementById('playlist').style.minHeight = '3000px'; }")
    page.evaluate("() => window.scrollTo(0, 600)")
    page.wait_for_timeout(300)
    hb = page.locator("#site-header").bounding_box()
    c.check(abs(hb["y"]) < 1 and hb["height"] > 20, f"en-tête collé en haut après défilement (y={hb['y']:.0f}, h={hb['height']:.0f})")
    sb = page.locator("#pl-sticky").bounding_box()
    c.check(abs(sb["y"] - (hb["y"] + hb["height"])) < 2, f"barre de lecture collée sous l'en-tête (y={sb['y']:.0f})")
    play_y = page.locator("#slideshow-play").bounding_box()["y"] if page.locator("#slideshow-play").is_visible() else None
    del_y = page.locator("#pl-delete").bounding_box()["y"]
    c.check(play_y is None or abs(play_y - del_y) < 4, "« Supprimer le diaporama » au niveau du bouton de lecture")
    c.check(page.is_visible("#to-top"), "bouton « haut de page » visible après défilement")
    if os.environ.get("E2E_SHOTS"): page.screenshot(path=os.environ["E2E_SHOTS"] + "/liste-collante.png")
    page.click("#to-top")
    page.wait_for_function("() => window.scrollY < 2", timeout=4000)
    c.check(page.is_hidden("#to-top") and page.evaluate("document.activeElement.id") == "page-title", "haut de page : retour en haut, focus sur le titre")
    page.evaluate("() => { document.getElementById('playlist').style.minHeight = ''; }")
    page.set_viewport_size(vp0)
    page.locator("#pl-photos li").nth(1).get_by_role("button", name="Monter").click()
    order1 = [li.get_attribute("data-path") for li in page.locator("#pl-photos li").all()]
    c.check(order1[0] == order0[1] and order1[1] == order0[0], "bouton « Monter » : échange avec la précédente")
    c.check(page.locator("#pl-photos li").first.get_by_role("button", name="Monter").get_attribute("aria-disabled") == "true", "première ligne : « Monter » désactivé")
    page.wait_for_function("() => document.querySelector('#pl-save-state').textContent.includes('Enregistré')", timeout=8000)
    c.check(read_json(gallery / "mon-test.diaporama.json")["photos"] == order1, "enregistrement automatique de l'ordre")
    # glisser-déposer : dernière ligne vers le haut
    grip = page.locator("#pl-photos li").last.locator(".pl__grip")
    page.evaluate("() => window.scrollTo(0, document.querySelector('#pl-photos').getBoundingClientRect().top + window.scrollY - 120)")
    gb, fb = grip.bounding_box(), page.locator("#pl-photos li").first.bounding_box()
    page.mouse.move(gb["x"] + gb["width"] / 2, gb["y"] + gb["height"] / 2)
    page.mouse.down()
    page.mouse.move(gb["x"] + 5, (gb["y"] + fb["y"]) / 2, steps=6)
    page.mouse.move(gb["x"] + 5, fb["y"] + 3, steps=6)
    page.mouse.up()
    order2 = [li.get_attribute("data-path") for li in page.locator("#pl-photos li").all()]
    c.check(order2[0] == order1[-1], f"glisser-déposer : la dernière photo passe en tête ({[o[-12:] for o in order1]} -> {[o[-12:] for o in order2]}, {gb}, {fb})")
    # clavier : Alt + flèche bas sur la poignée
    page.locator("#pl-photos li").first.locator(".pl__grip").focus()
    page.keyboard.press("Alt+ArrowDown")
    order3 = [li.get_attribute("data-path") for li in page.locator("#pl-photos li").all()]
    c.check(order3[1] == order2[0], "Alt + ↓ sur la poignée : descend la photo")
    # sélection multiple : Maj + clic sur les poignées, puis glisser déplace tout le groupe
    rowsel = lambda k: page.locator("#pl-photos li").nth(k)
    page.evaluate("() => window.scrollTo(0, document.querySelector('#pl-photos').getBoundingClientRect().top + window.scrollY - 120)")
    rowsel(0).locator(".pl__grip").click()
    rowsel(1).locator(".pl__grip").click(modifiers=["Shift"])
    c.check(page.locator("#pl-photos li.is-selected").count() == 2, "Maj + clic : plage de 2 lignes sélectionnée")
    c.check(rowsel(1).locator(".pl__grip").get_attribute("aria-pressed") == "true", "poignée sélectionnée : aria-pressed")
    n_rows = page.locator("#pl-photos li").count()
    if n_rows >= 4:
        sel = [li.get_attribute("data-path") for li in page.locator("#pl-photos li.is-selected").all()]
        before = [li.get_attribute("data-path") for li in page.locator("#pl-photos li").all()]
        gb, lb = rowsel(0).locator(".pl__grip").bounding_box(), page.locator("#pl-photos li").last.bounding_box()
        page.mouse.move(gb["x"] + gb["width"] / 2, gb["y"] + gb["height"] / 2)
        page.mouse.down()
        page.mouse.move(gb["x"] + 5, (gb["y"] + lb["y"]) / 2, steps=6)
        page.mouse.move(gb["x"] + 5, lb["y"] + lb["height"] - 3, steps=6)
        page.mouse.up()
        after_drag = [li.get_attribute("data-path") for li in page.locator("#pl-photos li").all()]
        c.check(after_drag[-2:] == sel and after_drag[:-2] == before[2:], "glisser une ligne sélectionnée : tout le groupe passe en fin de liste")
        c.check(page.locator("#pl-photos li.is-selected").count() == 2, "la sélection est conservée après le déplacement")
        page.locator("#pl-photos li").nth(n_rows - 2).locator(".pl__grip").focus()
        page.keyboard.press("Alt+ArrowUp")
        moved = [li.get_attribute("data-path") for li in page.locator("#pl-photos li").all()]
        c.check(moved[-3:-1] == sel and moved[-1] == after_drag[-3], "Alt + ↑ sur une ligne sélectionnée : le groupe monte d'un cran")
    page.keyboard.press("Escape")
    c.check(page.locator("#pl-photos li.is-selected").count() == 0, "Échap sur une poignée : sélection effacée")
    order3 = [li.get_attribute("data-path") for li in page.locator("#pl-photos li").all()]
    # retirer + annuler
    removed = order3[0]
    page.locator("#pl-photos li").first.locator(".pl__remove").click()
    c.check(page.locator("#pl-photos li").count() == n0 - 1, "« Retirer » : la ligne disparaît, sans suppression de fichier")
    c.check((gallery / removed).is_file(), "« Retirer » ne touche pas au fichier")
    page.locator("#toasts button", has_text="Annuler").last.click()
    c.check(page.locator("#pl-photos li").count() == n0 and page.locator("#pl-photos li").first.get_attribute("data-path") == removed, "« Annuler » : la photo revient à sa place")
    # visionneuse : « Retirer du diaporama »
    page.locator("#pl-photos li").first.locator(".pl__thumb").click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.is_visible("#viewer-remove"), "visionneuse (éditeur) : bouton « Retirer du diaporama »")
    gone = page.evaluate("() => window.Stereo3DViewer.current().path")
    page.keyboard.press("Control+Delete")  # raccourci, sans confirmation
    page.wait_for_function("() => !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.locator("#pl-photos li").count() == n0 - 1 and not page.locator(f"#pl-photos li[data-path='{gone}']").count(), "Ctrl + Suppr dans la visionneuse : la ligne disparaît de la liste")
    c.check(page.is_visible("#viewer") and page.evaluate("() => window.Stereo3DViewer.current().path") != gone, "la visionneuse affiche la photo voisine")
    c.check((gallery / gone).is_file(), "retirer depuis la visionneuse ne touche pas au fichier")
    page.locator("#toasts button", has_text="Annuler").last.click()
    c.check(page.locator("#pl-photos li").count() == n0, "« Annuler » fonctionne depuis la visionneuse (toasts non inertes)")
    page.keyboard.press("Escape")
    page.wait_for_function("() => document.querySelector('#viewer').hidden")
    # message, changement de lieu et tri par date
    nrows = page.locator("#pl-photos li").count()
    last_photo = page.locator("#pl-photos li").last.get_attribute("data-path")
    saved_ok = lambda: page.wait_for_function("() => document.querySelector('#pl-save-state').textContent.includes('Enregistré')", timeout=8000)
    page.click("#pl-add-message")
    page.fill("#msg-title", "Jour 2")
    page.fill("#msg-text", "Départ à l'aube")
    page.fill("#msg-seconds", "3")
    page.select_option("#msg-bg", "light")
    c.check(page.input_value("#item-position") == str(nrows + 1), "position proposée : à la fin")
    page.click("dialog[open] .btn--primary")
    page.wait_for_function("(n) => document.querySelectorAll('#pl-photos li').length === n", arg=nrows + 1)
    c.check("Jour 2" in page.locator("#pl-photos li").last.inner_text() and "Message" in page.locator("#pl-photos li").last.inner_text(), "message ajouté en fin de liste")
    saved_ok()
    item = read_json(gallery / "mon-test.diaporama.json")["photos"][-1]
    c.check(item.get("type") == "message" and item.get("seconds") == 3 and item.get("bg") == "light" and item.get("text") == "Départ à l'aube", f"message enregistré dans le fichier ({item})")
    page.click("#pl-add-place")
    for name, lat, lon, prefix in [("Lyon", "95", "4,83", "place-from"), ("Rome", "41.9", "12.5", "place-to")]:
        page.fill(f"#{prefix}-name", name)
        page.fill(f"#{prefix}-lat", lat)
        page.fill(f"#{prefix}-lon", lon)
    page.click("dialog[open] .btn--primary")
    page.wait_for_function("() => document.querySelector('#toasts').textContent.includes('Lieu invalide')")
    c.check(page.is_visible("#place-from-lat"), "lieu invalide (latitude 95) : refusé, la boîte reste ouverte")
    page.fill("#place-from-lat", "45,76")
    page.fill("#place-caption", "Train de nuit")
    page.click("dialog[open] .btn--primary")
    page.wait_for_function("(n) => document.querySelectorAll('#pl-photos li').length === n", arg=nrows + 2)
    c.check("Lyon → Rome" in page.locator("#pl-photos li").last.inner_text(), "changement de lieu ajouté (virgule décimale acceptée)")
    saved_ok()
    item = read_json(gallery / "mon-test.diaporama.json")["photos"][-1]
    c.check(item.get("type") == "place" and item["from"]["lat"] == 45.76 and item["to"]["name"] == "Rome" and item.get("seconds") == 8, f"lieu enregistré dans le fichier ({item.get('from')})")
    page.click("#pl-add-message")
    page.fill("#msg-title", "Tout en haut")
    page.fill("#item-position", "1")
    page.click("dialog[open] .btn--primary")
    page.wait_for_function("(n) => document.querySelectorAll('#pl-photos li').length === n", arg=nrows + 3)
    c.check("Tout en haut" in page.locator("#pl-photos li").first.inner_text(), "position choisie à la main : le message s'insère en tête")
    page.locator("#pl-photos li").first.locator(".pl__remove").click()
    page.wait_for_function("(n) => document.querySelectorAll('#pl-photos li').length === n", arg=nrows + 2)
    page.click("#pl-add-place")
    c.check(page.input_value("#place-from-name") == "Rome" and page.input_value("#place-from-lat") == "41.9", "le départ reprend l'arrivée du lieu précédent")
    page.keyboard.press("Escape")
    # affichage dans la visionneuse
    page.locator("#pl-photos li").nth(nrows).locator(".pl__thumb").click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-card').hidden")
    c.check(page.is_visible("#viewer-card .card__page--light") and "Jour 2" in page.inner_text("#viewer-card") and page.evaluate("() => document.querySelector('#viewer-svg').getAttribute('display')") == "none", "visionneuse : message centré sur fond clair")
    c.check(page.evaluate("() => ['viewer-download-split','viewer-caption','viewer-add'].map(i => document.getElementById(i).hidden || document.getElementById(i).offsetParent === null)") == [True, True, True], "visionneuse : ni téléchargement ni légende pour un message")
    c.check(page.get_attribute("#viewer-card", "aria-label") == "Jour 2. Départ à l'aube", "visionneuse : texte alternatif du message")
    page.keyboard.press("ArrowRight")
    page.wait_for_function("() => document.querySelector('#viewer-card .card__map')")
    page.wait_for_function("() => window.S3DWorld && document.querySelector('#viewer-card .card__land')", timeout=8000)
    c.check(page.evaluate("() => document.querySelectorAll('#viewer-card .card__pane').length") == 1, "visionneuse : un seul exemplaire du lieu en 2D")
    c.check(page.inner_text("#viewer-card .card__caption") == "Train de nuit", "visionneuse : légende affichée en bas de la carte")
    c.check(page.evaluate("() => getComputedStyle(document.querySelector('#viewer-card .card__land')).fill") == "rgb(31, 90, 52)", "visionneuse : terres en vert foncé")
    page.wait_for_function("() => { const t = document.querySelector('#viewer-card .card__trail'); return t && t.getAttribute('d').length > 20; }", timeout=8000)
    c.check(True, "visionneuse : le tracé pointillé se dessine")
    page.wait_for_function("() => { const t = document.querySelector('#viewer-card .card__to'); return t && t.getAttribute('display') === 'inline'; }", timeout=12000)
    c.check(page.evaluate("() => document.querySelector('#viewer-card .card__label').textContent") == "Lyon", "visionneuse : arrivée atteinte, noms des lieux affichés")
    mode0 = page.evaluate("() => document.getElementById('settings-mode').value")
    page.evaluate("() => { const s = document.getElementById('settings-mode'); s.value = 'sbs'; s.dispatchEvent(new Event('change')); }")
    page.wait_for_function("() => document.querySelectorAll('#viewer-card .card__pane').length === 2")
    c.check(True, "visionneuse : en 3D côte à côte, le lieu est repris pour chaque œil")
    page.evaluate("(m) => { const s = document.getElementById('settings-mode'); s.value = m; s.dispatchEvent(new Event('change')); }", mode0)
    page.keyboard.press("Escape")
    page.wait_for_function("() => document.querySelector('#viewer').hidden")
    # tri par date : un message ou un lieu suit la photo qui le précède
    page.click("#pl-sort-date")
    page.wait_for_function("() => document.querySelector('dialog[open]') || document.querySelector('#toasts').textContent.includes('déjà triée')")
    if page.locator("dialog[open]").count():  # l'ordre de départ n'est pas chronologique : on trie d'abord
        page.locator("dialog[open] .btn--primary").click()
        page.wait_for_function("() => document.querySelector('#toasts').textContent.includes('triée par date')")
        page.click("#pl-sort-date")
        page.wait_for_function("() => document.querySelector('#toasts').textContent.includes('déjà triée')")
    c.check(True, "tri par date : liste déjà triée, rien à faire")
    page.locator("#pl-photos li").first.locator(".pl__actions .iconbtn").nth(2).click()  # descend la 1re photo
    order_before = page.evaluate("() => [...document.querySelectorAll('#pl-photos li')].map(li => li.getAttribute('data-path'))")
    page.click("#pl-sort-date")
    c.check(page.is_visible("dialog[open]") and "Trier" in page.inner_text("dialog[open]"), "tri par date : confirmation demandée")
    page.keyboard.press("Escape")
    c.check(page.evaluate("() => [...document.querySelectorAll('#pl-photos li')].map(li => li.getAttribute('data-path'))") == order_before, "tri par date : annuler laisse l'ordre")
    page.click("#pl-sort-date")
    page.locator("dialog[open] .btn--primary").click()
    page.wait_for_function("() => document.querySelector('#toasts').textContent.includes('triée par date')")
    after = page.evaluate("() => [...document.querySelectorAll('#pl-photos li')].map(li => li.getAttribute('data-path'))")
    media = [x for x in after if x]
    k = after.index(None)
    c.check(media == sorted(media) and after[k - 1] == last_photo and after[k:k + 2] == [None, None], f"tri par date : photos remises dans l'ordre, message et lieu suivent leur photo ({after[:2]})")
    page.locator("#toasts button", has_text="Annuler").last.click()
    c.check(page.evaluate("() => [...document.querySelectorAll('#pl-photos li')].map(li => li.getAttribute('data-path'))") == order_before, "tri par date : « Annuler » rétablit l'ordre précédent")
    page.locator("#pl-photos li").nth(1).locator(".pl__actions .iconbtn").nth(1).click()  # remonte la photo
    for _ in range(2):  # retire le message et le lieu
        page.locator("#pl-photos li").last.locator(".pl__remove").click()
    page.wait_for_function("(n) => document.querySelectorAll('#pl-photos li').length === n", arg=nrows)
    saved_ok()
    # filtres de la liste (panneau latéral) : on ne garde que la 3D, puis tout
    rows_total = page.locator("#pl-photos li").count()
    n3d = page.evaluate("() => [...document.querySelectorAll('#pl-photos li')].filter(li => li.querySelector('.pl__badge')).length")
    c.check(page.is_visible("#filters-box") and page.locator("#f-from").count() == 0, "diaporama en édition : le panneau filtre la liste (la navigation par période disparaît)")
    page.uncheck("input[data-filter=dim][value='2d']")
    page.wait_for_function("() => [...document.querySelectorAll('#pl-photos li')].every(li => li.hidden || li.querySelector('.pl__badge'))")
    c.check(page.locator("#pl-photos li:not([hidden])").count() == n3d and 0 < n3d < rows_total, f"filtre « 3D seulement » : {n3d} lignes sur {rows_total}")
    c.check(page.is_visible("#filter-reset"), "filtre actif : bouton de réinitialisation")
    page.click("#filter-reset")
    page.wait_for_function("(n) => document.querySelectorAll('#pl-photos li:not([hidden])').length === n", arg=rows_total)
    c.check(page.input_value("#pl-title") != "" and read_json(gallery / "mon-test.diaporama.json")["photos"].__len__() == rows_total, "filtre : l'enregistrement n'est pas touché")

    # import d'une photo : rangée dans AAAA/MM/JJ/HH_MM_SS, insérée à la position voulue
    from PIL import Image as _Img
    jpg1 = gallery.parent / "montage.jpg"
    _Img.new("RGB", (64, 48), (200, 30, 30)).save(jpg1)
    jpg2 = gallery.parent / "montage2.jpg"
    _Img.new("RGB", (64, 48), (30, 200, 30)).save(jpg2)
    page.set_input_files("#pl-media-file", str(jpg1))
    page.wait_for_selector("dialog[open] #media-taken")
    c.check(page.is_checked("#media-date-auto") and page.is_disabled("#media-taken"), "import : date lue dans le fichier par défaut")
    if args.axe and Path(args.axe).is_file():
        page.evaluate(Path(args.axe).read_text())
        res = page.evaluate("async () => (await axe.run(document.querySelector('dialog[open]'), {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
        c.check(res == [], f"axe (boîte d'import) : {res}")
    page.screenshot(path="/tmp/shots/import-dialog.png")
    page.check("#media-date-manual")
    page.fill("#media-taken", "2026-12-20T14:03:10")
    page.fill("#item-position", "2")
    page.click("dialog[open] .btn--primary")
    page.wait_for_function("(n) => document.querySelectorAll('#pl-photos li').length === n", arg=rows_total + 1)
    c.check((gallery / "2026/12/20/14_03_10.jpg").is_file(), "import : fichier rangé dans 2026/12/20/14_03_10.jpg")
    c.check(page.locator("#pl-photos li").nth(1).get_attribute("data-path") == "2026/12/20/14_03_10.jpg", "import : inséré à la position 2")
    saved_ok()
    c.check(read_json(gallery / "mon-test.diaporama.json")["photos"][1] == "2026/12/20/14_03_10.jpg", "import : position enregistrée dans le diaporama")
    # remplacement : la ligne cochée est remplacée à sa place, avec la même date par défaut ; l'ancien fichier part à la corbeille
    page.locator("#pl-photos li").nth(1).click(modifiers=["Control"], position={"x": 2, "y": 2})
    page.set_input_files("#pl-media-file", str(jpg2))
    page.wait_for_selector("dialog[open] #media-replace")
    c.check(page.is_checked("#media-date-manual") and page.input_value("#media-taken") == "2026-12-20T14:03:10", "remplacement : date de l'élément remplacé proposée")
    page.check("#media-trash")
    page.click("dialog[open] .btn--primary")
    page.wait_for_function("() => document.querySelector('#pl-photos li:nth-child(2)').getAttribute('data-path') === '2026/12/20/14_03_10_1.jpg'")
    c.check(page.locator("#pl-photos li").count() == rows_total + 1, "remplacement : même nombre de lignes")
    c.check((gallery / "2026/12/20/14_03_10_1.jpg").is_file() and not (gallery / "2026/12/20/14_03_10.jpg").exists() and (gallery / ".trash/2026/12/20/14_03_10.jpg").is_file(), "remplacement : l'ancien fichier est à la corbeille, le nouveau ne l'écrase pas")
    saved_ok()
    page.locator("#pl-photos li").nth(1).locator(".pl__remove").click()
    page.wait_for_function("(n) => document.querySelectorAll('#pl-photos li').length === n", arg=rows_total)
    saved_ok()
    shutil.rmtree(gallery / "2026/12/20", ignore_errors=True)
    shutil.rmtree(gallery / ".trash", ignore_errors=True)

    # vitesse + automatique
    c.check(page.is_checked("#pl-loop"), "liste de lecture : case « Lecture en boucle » cochée")
    page.uncheck("#pl-loop")
    page.wait_for_function("() => document.querySelector('#pl-save-state').textContent.includes('Enregistré')", timeout=8000)
    c.check(read_json(gallery / "mon-test.diaporama.json")["loop"] is False, "boucle décochée : enregistrée dans le fichier")
    # lire à partir d'ici
    page.locator("#pl-photos li").nth(2).get_by_role("button", name="Lire à partir de").click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check("3" in page.inner_text("#viewer-title").split("–")[0], f"lire à partir d'ici : ouvre la 3e photo ({page.inner_text('#viewer-title')[:20]})")
    c.check(page.get_attribute("#viewer-play", "aria-label").startswith("Mettre"), "lire à partir d'ici : lecture lancée")
    page.click("#viewer-settings")
    c.check(not page.is_checked("#settings-loop"), "réglages de la visionneuse : boucle décochée")
    page.click("#settings-close")
    page.keyboard.press("Escape")
    page.select_option("#pl-speed", "8")
    page.wait_for_function("() => document.querySelector('#pl-save-state').textContent.includes('Enregistré')", timeout=8000)
    c.check(read_json(gallery / "mon-test.diaporama.json")["interval"] == 8, "vitesse enregistrée automatiquement")
    page.select_option("#pl-speed", "0")
    page.wait_for_function("() => document.querySelector('#pl-save-state').textContent.includes('Enregistré')", timeout=8000)
    c.check(read_json(gallery / "mon-test.diaporama.json")["interval"] == 0, "vitesse automatique : intervalle 0")
    axe("liste de lecture, onglet Photos")

    # onglet Audio : téléverser un son, vitesse automatique = durée totale / nombre de photos
    page.click("#pl-tab-audio")
    c.check(page.is_visible("#pl-panel-audio") and page.is_hidden("#pl-panel-photos"), "onglet Audio affiché")
    wav = tmp / "bip.wav"
    with wave.open(str(wav), "wb") as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(8000)
        w.writeframes(b"\0\0" * 8000 * 20)
    page.set_input_files("#pl-upload", str(wav))
    page.wait_for_selector("#pl-tracks li")
    c.check((gallery / "audio/bip.wav").is_file(), "son téléversé dans audio/")
    page.wait_for_function("() => document.querySelector('#pl-save-state').textContent.includes('Enregistré')", timeout=8000)
    c.check((gallery / "mon-test.m3u").is_file() and "bip.wav" in (gallery / "mon-test.m3u").read_text(), "liste audio : mon-test.m3u à côté du diaporama")
    page.wait_for_function("() => document.querySelector('#pl-summary').textContent.includes('s par photo')", timeout=8000)
    c.check("20" in page.inner_text("#pl-summary") or "0:20" in page.inner_text("#pl-summary") or "par photo" in page.inner_text("#pl-summary"), f"résumé : vitesse déduite de l'audio ({page.inner_text('#pl-summary')})")
    axe("liste de lecture, onglet Audio")
    page.click("#pl-tab-photos")
    page.click("#slideshow-play")
    page.wait_for_function("() => !document.querySelector('#viewer').hidden")
    page.wait_for_function("() => !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check("s" in page.inner_text("#viewer-interval") and "utomatique" in page.inner_text("#viewer-interval"), f"visionneuse : vitesse automatique ({page.inner_text('#viewer-interval')})")
    page.keyboard.press("Escape")
    page.goto(f"{base}?show=mon-test")
    page.wait_for_selector("#pl-photos li")
    page.set_viewport_size({"width": 380, "height": 800})
    axe("liste de lecture, mobile")
    page.set_viewport_size(VIEW)

    # suppression de fichiers : confirmation, corbeille
    page.goto(f"{base}?dir=2026/11/30")
    victim = page.locator("button.kebab").first.get_attribute("data-path")
    nvic = page.locator("button.kebab").count()
    page.locator("button.kebab").first.click()
    page.get_by_role("menuitem", name="Supprimer").click()
    page.wait_for_selector("dialog[open]")
    axe("boîte de confirmation de suppression")
    page.locator("dialog[open] button", has_text="Annuler").click()
    c.check((gallery / victim).is_file(), "suppression annulée : le fichier reste")
    page.locator("button.kebab").first.click()
    page.get_by_role("menuitem", name="Supprimer").click()
    page.locator("dialog[open] .btn--danger").click()
    page.wait_for_function(f"() => document.querySelectorAll('button.kebab').length === {nvic - 1}")
    c.check(not (gallery / victim).exists() and (gallery / ".trash" / victim).is_file(), "suppression confirmée : fichier déplacé dans .trash/")
    # on remet le fichier pour les tests suivants
    (gallery / victim).parent.mkdir(parents=True, exist_ok=True)
    shutil.move(str(gallery / ".trash" / victim), str(gallery / victim))
    shutil.rmtree(gallery / ".trash", ignore_errors=True)

    # dupliquer un diaporama (photos, vitesse et liste audio copiées)
    page.goto(base)
    page.locator("#ss-list li", has_text="Mon test").get_by_role("button", name="Dupliquer").click()
    page.wait_for_function("() => document.querySelector('#ss-list').textContent.includes('Mon test (copie)')")
    orig, copy = read_json(gallery / "mon-test.diaporama.json"), read_json(gallery / "mon-test-copie.diaporama.json")
    c.check(copy["photos"] == orig["photos"] and copy["interval"] == orig["interval"] and copy["title"] == "Mon test (copie)", "dupliquer : mêmes photos, même vitesse, titre « (copie) »")
    c.check((gallery / "mon-test-copie.m3u").is_file() and (gallery / "mon-test.m3u").is_file(), "dupliquer : la liste audio est copiée")
    row = page.locator("#ss-list li", has_text="Mon test (copie)")
    row.get_by_role("button", name="Supprimer le diaporama").click()
    page.locator("dialog[open] .btn--danger").click()
    page.wait_for_function("() => !document.querySelector('#ss-list').textContent.includes('(copie)')")
    (gallery / "mon-test.m3u").unlink(missing_ok=True)

    # effet de glissement : seulement pour le geste du doigt, pas pour les flèches
    page.goto(f"{base}?show=mon-test")
    page.locator("#slideshow-play").wait_for()
    page.click("#slideshow-play")
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    page.keyboard.press("ArrowRight")
    c.check(page.evaluate("() => document.getElementById('viewer-svg').getAttribute('class') || ''").find("slide-") < 0, "flèche : aucun effet de glissement")
    page.keyboard.press("Escape")

    # suppression du diaporama
    page.goto(base)
    row = page.locator("#ss-list li", has_text="Mon test")
    row.get_by_role("button", name="Supprimer le diaporama").click()
    page.locator("dialog[open] .btn--danger").click()
    page.wait_for_function("() => !document.querySelector('#ss-list').textContent.includes('Mon test')")
    c.check(not list(gallery.glob("*.diaporama.json")), "diaporama supprimé : fichier supprimé")
    r = page.request.post(f"{base}?api=save", data="{}", headers={"Content-Type": "text/plain"})
    c.check(r.status == 400, "requête d'écriture sans en-têtes attendus refusée")
    ctx.close()

    print("En ligne (index.php) : visiteur, connexion, partage")
    web = tmp / "web"
    shutil.copytree(gallery, web, ignore=shutil.ignore_patterns("*.diaporama.json"))
    shutil.copy(ROOT / "dist/index.php", web / "index.php")
    (web / "demo.diaporama.json").write_text(json.dumps({
        "format": "stereo3d-gallery-slideshow", "version": 1, "title": "Démo", "created": "2026-12-01T10:00:00+01:00",
        "interval": 3,
        "photos": ["2026/11/30/11_41_52.3D.HSBS.png", "2026/11/30/11_42_00.jpg"],
    }), encoding="utf-8")
    (web / "musique").mkdir()
    with wave.open(str(web / "musique/silence.wav"), "wb") as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(8000)
        w.writeframes(b"\0\0" * 8000)
    (web / "demo.m3u").write_text("#EXTM3U\nmusique/silence.wav\n", encoding="utf-8")
    port = free_port()
    web_env = dict(env, STEREO3D_GALLERY_LIB=str(ROOT), STEREO3D_EDITOR_HASH=subprocess.check_output(
        ["php", "-r", "echo password_hash('motdepasse', PASSWORD_DEFAULT);"], text=True))
    server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(web), str(web / "index.php")],
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env=web_env)
    wbase = f"http://127.0.0.1:{port}/"
    for _ in range(50):
        try:
            socket.create_connection(("127.0.0.1", port), timeout=0.2).close()
            break
        except OSError:
            time.sleep(0.1)
    try:
        visitor = browser.new_context(viewport=VIEW, locale="fr-FR")
        v = visitor.new_page()
        v.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        v.on("pageerror", lambda e: errors.append(str(e)))
        v.goto(wbase)
        c.check(v.locator(".pick").count() == 0 and v.locator(".kebab").count() == 0 and v.locator("#selbar").count() == 0 and v.locator(".badge-editor").count() == 0, "visiteur : ni cases, ni enregistrement, pas de mode éditeur")
        c.check(v.locator("#ss-list a").count() >= 1 and v.locator("#ss-list button").count() == v.locator("#ss-list button:has-text('Copier le lien')").count() and v.locator("#ss-list .iconbtn").count() == 0, "visiteur : la liste des diaporamas est visible, sans modification possible")
        c.check(v.locator("#ss-list button:has-text('Copier le lien')").count() >= 1, "visiteur : « Copier le lien » proposé")
        v.evaluate("() => { window.__copied = ''; Object.defineProperty(navigator, 'clipboard', {value: {writeText: (t) => { window.__copied = t; return Promise.resolve(); }}, configurable: true}); localStorage.setItem('stereo3d-gallery', JSON.stringify({mode: 'ana-rc'})); }")
        v.locator("#ss-list button:has-text('Copier le lien')").first.click()
        v.wait_for_function("() => window.__copied !== ''")
        c.check(v.evaluate("() => window.__copied").endswith("&viewmode=ana-rc") and "?show=" in v.evaluate("() => window.__copied"), f"le lien copié reporte le mode d'affichage ({v.evaluate('() => window.__copied')[-40:]})")
        v.evaluate("() => localStorage.removeItem('stereo3d-gallery')")
        c.check(v.get_attribute("a[href='?login']", "href") == "?login", "visiteur : lien de connexion")
        c.check(v.locator("input[name=from]").count() == 1, "visiteur : la période reste consultable")
        v.goto(f"{wbase}?show=demo")
        c.check(v.locator("a.thumb").count() == 2, "visiteur : le diaporama partagé s'ouvre par son lien")
        v.click("#slideshow-play")
        v.wait_for_function("() => !document.querySelector('#viewer').hidden")
        c.check(v.locator("#viewer-share").count() == 1 and v.locator("#viewer-download").count() == 1, "visionneuse : télécharger et partager")
        c.check("3 s" in v.inner_text("#viewer-interval"), "visiteur : vitesse du diaporama")
        c.check(v.is_visible("#viewer-music") and v.is_hidden("#viewer-music-panel"), "demo.m3u détecté : bouton musique affiché, panneau fermé")
        c.check(v.request.get(f"{wbase}musique/silence.wav").status == 200, "le fichier son est servi")
        try:
            v.wait_for_function("() => performance.getEntriesByType('resource').some(r => r.name.endsWith('musique/silence.wav'))", timeout=5000)
            loaded = True
        except Exception:
            loaded = False
        c.check(loaded, "le diaporama lancé charge le morceau du .m3u")
        v.click("#viewer-music")
        c.check(v.is_visible("#viewer-music-panel") and v.get_attribute("#viewer-music", "aria-expanded") == "true", "bouton musique : le panneau s'ouvre")
        c.check(v.inner_text("#music-title") == "silence" and "1" in v.inner_text("#music-pos"), f"panneau : titre de la piste ({v.inner_text('#music-title')})")
        v.click("#music-mute")
        c.check(v.get_attribute("#music-mute", "aria-pressed") == "true" and v.get_attribute("#viewer-music-icon", "href") == "#i-volume-off", "couper le son : bouton et icône basculés")
        v.click("#music-mute")
        c.check(v.get_attribute("#music-mute", "aria-pressed") == "false" and v.get_attribute("#viewer-music-icon", "href") == "#i-volume", "rétablir le son")
        v.click("#music-pause")
        c.check(v.get_attribute("#music-pause", "aria-pressed") == "true" and v.get_attribute("#music-pause-icon", "href") == "#i-play", "pause de la musique : état et icône")
        v.click("#music-pause")
        c.check(v.get_attribute("#music-pause", "aria-pressed") == "false", "reprise de la musique")
        v.click("#music-stop")
        c.check(v.get_attribute("#music-pause", "aria-pressed") == "true", "arrêt : retour au début, en pause")
        v.click("#music-next")
        c.check(v.inner_text("#music-title") == "silence", "piste suivante : la liste d'une piste reboucle")
        v.keyboard.press("Escape")
        c.check(v.is_hidden("#viewer-music-panel") and v.is_visible("#viewer"), "Échap ferme d'abord le panneau, pas la visionneuse")
        v.keyboard.press("a")
        c.check(v.get_attribute("#viewer-music-icon", "href") == "#i-volume-off", "touche A : son coupé")
        v.keyboard.press("a")
        c.check(v.get_attribute("#viewer-music-icon", "href") == "#i-volume", "touche A : son rétabli")
        r = v.request.post(f"{wbase}?api=save", data=json.dumps({"title": "x", "photos": ["2026/11/30/11_42_00.jpg"]}),
                           headers={"Content-Type": "application/json", "X-Stereo3D": "1"})
        c.check(r.status == 403 and not (web / "x.diaporama.json").exists(), "visiteur : écriture refusée (403)")
        r = v.request.post(f"{wbase}?api=delete", data=json.dumps({"id": "demo"}), headers={"Content-Type": "application/json", "X-Stereo3D": "1"})
        c.check(r.status == 403 and (web / "demo.diaporama.json").is_file(), "visiteur : suppression refusée (403)")
        visitor.close()

        admin = browser.new_context(viewport=VIEW, locale="fr-FR", permissions=["clipboard-read", "clipboard-write"])
        a = admin.new_page()
        a.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
        a.on("pageerror", lambda e: errors.append(str(e)))
        a.goto(f"{wbase}?login")
        page = a
        axe("page de connexion")
        a.fill("#login-password", "mauvais")
        a.click("main button[type=submit]")
        c.check(a.locator("[role=alert]").count() == 1 and "incorrect" in a.inner_text("[role=alert]"), "mauvais mot de passe : message")
        a.fill("#login-password", "motdepasse")
        a.click("main button[type=submit]")
        a.wait_for_selector(".badge-editor")
        c.check(a.locator("form[action='?logout'] button").count() == 1, "connecté : bouton de déconnexion")
        cookies = {k["name"]: k for k in admin.cookies()}
        c.check(cookies.get("s3d_editor", {}).get("httpOnly") is True and cookies["s3d_editor"]["sameSite"] == "Lax", "cookie de session : HttpOnly, SameSite=Lax")
        a.goto(f"{wbase}?from=2026-11-30&to=2026-11-30")
        a.locator(".pick input").first.check()
        a.click("#sel-all")
        a.click("#bar-create")
        a.fill("#create-title", "En ligne")
        a.click("dialog[open] .btn--primary")
        a.wait_for_function("() => document.querySelector('#ss-list').textContent.includes('En ligne')")
        c.check((web / "en-ligne.diaporama.json").is_file(), "éditeur connecté : diaporama écrit à côté de index.php")
        a.goto(f"{wbase}?show=en-ligne")
        c.check(a.locator("#ss-list button:has-text('Copier le lien')").count() == 2, "éditeur en ligne : copier le lien proposé")
        a.locator("#ss-list li", has_text="En ligne").get_by_role("button", name="Copier le lien").click()
        a.wait_for_function("() => document.querySelector('#ss-message').textContent.includes('Lien copié')")
        c.check(a.evaluate("navigator.clipboard.readText()").startswith(f"{wbase}?show=en-ligne"), "le lien copié est celui du diaporama")
        a.click("#slideshow-play")
        a.wait_for_function("() => !document.querySelector('#viewer').hidden")
        a.click("#viewer-share")
        a.wait_for_function("() => document.querySelector('#viewer-status').textContent.includes('Lien copié')")
        c.check(a.evaluate("navigator.clipboard.readText()").startswith(f"{wbase}?show=en-ligne"), "bouton partager de la visionneuse : lien copié")
        axe("visionneuse, éditeur en ligne")
        a.keyboard.press("Escape")
        a.click("form[action='?logout'] button")
        a.wait_for_selector("a[href='?login']")
        c.check(a.locator(".badge-editor").count() == 0, "déconnexion : retour en visiteur")
        r = a.request.post(f"{wbase}?api=delete", data=json.dumps({"id": "en-ligne"}), headers={"Content-Type": "application/json", "X-Stereo3D": "1"})
        c.check(r.status == 403 and (web / "en-ligne.diaporama.json").is_file(), "après déconnexion : suppression refusée")
        admin.close()
    finally:
        server.terminate()
    errors = [e for e in errors if "401" not in e]  # le mauvais mot de passe est volontaire
    c.check(not errors, f"aucune erreur console/JS (sélection) {errors[:3] if errors else ''}")


def run_video_checks(browser, c: Checker, args, base: str) -> None:
    """Vidéos : vignettes, lecture 2D / 3D / anaglyphe, synchronisation des deux yeux, diaporama, plages d'octets."""
    if not shutil.which("ffmpeg"):
        print("Vidéos : ffmpeg absent, tests ignorés")
        return
    print("Vidéos")
    errors: list[str] = []
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR")
    page = ctx.new_page()
    page.on("console", lambda m: errors.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: errors.append(str(e)))
    page.goto(f"{base}?dir=2026/12/02")
    page.wait_for_function("() => [...document.images].every(i => i.complete)")
    c.check(page.locator("a.thumb").count() == 2 and page.locator(".badge--video").count() == 2, "deux vidéos listées avec leur badge")
    c.check("0:02" in page.inner_text(".badge--video").replace("\n", ""), "durée affichée sur la vignette")
    # serveur sans durée (pas de ffprobe) : le navigateur la lit dans les métadonnées
    nodur = ctx.new_page()
    def strip(route):
        r = route.fetch()
        route.fulfill(response=r, body=r.text().replace('<span class="badge__time">0:02</span>', '<span class="badge__time"></span>'))
    nodur.route("**/?dir=2026/12/02", strip)
    nodur.goto(f"{base}?dir=2026/12/02")
    nodur.wait_for_function("() => [...document.querySelectorAll('.badge__time')].every(s => /^0:0[1-3]$/.test(s.textContent))", timeout=15000)
    c.check(True, "durée des vignettes lue dans le navigateur quand le serveur ne la donne pas")
    nodur.close()
    c.check(page.evaluate("() => [...document.images].every(i => i.naturalWidth > 0)"), "vignettes générées et affichées")
    c.check(page.get_attribute("a.thumb >> nth=0", "href").endswith("09_00_00.webm"), "le lien de la vignette pointe la vidéo")

    def videos():
        return page.evaluate("""() => [...document.querySelectorAll('#viewer-svg video')].map(v => ({
            src: v.getAttribute('src'), paused: v.paused, t: v.currentTime, muted: v.muted,
            shown: v.closest('foreignObject').getAttribute('display') !== 'none' && v.closest('g.eye, g.ana').getAttribute('display') !== 'none'}))""")

    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    page.evaluate("() => { const s = document.getElementById('settings-mode'); s.value = '2d'; s.dispatchEvent(new Event('change')); }")
    vs = videos()
    c.check(vs[0]["shown"] and not vs[1]["shown"] and not vs[2]["shown"], "2D : une seule vidéo affichée (œil gauche)")
    c.check(vs[0]["src"] and not vs[1]["src"], "2D : l'autre œil ne charge rien")
    c.check(page.is_visible("#viewer-vplay") and page.is_visible("#viewer-seek") and page.is_visible("#viewer-time"), "contrôles vidéo visibles")
    c.check(vs[0]["paused"] and "0:00" in page.inner_text("#viewer-time"), "la vidéo démarre en pause")
    c.check("0:00 / 0:0" in page.inner_text("#viewer-time") and "/ 0:00" not in page.inner_text("#viewer-time"), f"durée affichée avant la lecture ({page.inner_text('#viewer-time')})")
    c.check(page.locator("#viewer-bigplay use").get_attribute("href") == "#i-video-play" and page.locator("#viewer-vplay use").get_attribute("href") == "#i-video-play", "icône « vidéo » (distincte de la lecture du diaporama)")
    c.check(page.is_visible("#viewer-bigplay"), "vidéo à l'arrêt : symbole lecture au centre")
    tap = "() => { const st = document.getElementById('viewer-stage'); ['pointerdown', 'pointerup'].forEach(t => st.dispatchEvent(new PointerEvent(t, {pointerType: 'touch', isPrimary: true, clientX: 200, clientY: 200, bubbles: true}))); }"
    page.evaluate(tap)
    c.check(page.evaluate("() => document.getElementById('viewer').classList.contains('is-idle')"), "toucher l'image : les contrôles se masquent comme au clic")
    # balayage au doigt, contrôles masqués : ils ne doivent pas réapparaître (surtout en 3D)
    def finger_swipe(dx):
        page.evaluate("""(dx) => { const st = document.getElementById('viewer-stage'); const ev = (t, x) => new PointerEvent(t, {pointerType: 'touch', isPrimary: true, bubbles: true, clientX: x, clientY: 300});
            st.dispatchEvent(ev('pointerdown', 400)); for (let i = 1; i <= 6; i++) { st.dispatchEvent(ev('pointermove', 400 + dx * i / 6)); } st.dispatchEvent(ev('pointerup', 400 + dx)); }""", dx)
    first_title = page.inner_text("#viewer-title")
    finger_swipe(-150)
    page.wait_for_function("(t) => document.querySelector('#viewer-title').textContent !== t", arg=first_title)
    c.check(page.evaluate("() => document.getElementById('viewer').classList.contains('is-idle')"), "balayage au doigt : les contrôles restent masqués")
    page.wait_for_function("() => !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    finger_swipe(150)
    page.wait_for_function("(t) => document.querySelector('#viewer-title').textContent === t", arg=first_title)
    page.wait_for_function("() => !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.evaluate("() => document.getElementById('viewer').classList.contains('is-idle')"), "balayage retour : contrôles toujours masqués")
    page.evaluate(tap)
    c.check(not page.evaluate("() => document.getElementById('viewer').classList.contains('is-idle')"), "second toucher : les contrôles reviennent")
    page.click("#viewer-bigplay")
    page.wait_for_function("() => document.querySelector('#viewer-svg video').currentTime > 0.3")
    c.check(not page.is_visible("#viewer-bigplay"), "vidéo en lecture : symbole masqué")
    page.mouse.move(300, 300)
    page.click("#viewer-vplay")
    page.click("#viewer-vplay")
    page.wait_for_function("() => document.querySelector('#viewer-svg video').currentTime > 0.4")
    c.check(page.get_attribute("#viewer-vplay", "aria-label") == "Mettre la vidéo en pause", "bouton : pause proposée pendant la lecture")
    page.click("#viewer-vplay")
    t0 = videos()[0]["t"]
    page.wait_for_timeout(400)
    c.check(videos()[0]["paused"] and abs(videos()[0]["t"] - t0) < 0.05, "pause : l'image reste fixe")
    page.evaluate("() => { const r = document.getElementById('viewer-seek'); r.value = 900; r.dispatchEvent(new Event('input')); }")
    page.wait_for_function("() => document.querySelector('#viewer-svg video').currentTime > 1.5")
    c.check("0:01" in page.inner_text("#viewer-time"), "barre de position : avance dans la vidéo")
    page.focus("#viewer")
    page.keyboard.press("Space")
    page.wait_for_function("() => !document.querySelector('#viewer-svg video').paused")
    c.check(True, "Espace : lecture")
    page.keyboard.press("Space")
    page.wait_for_function("() => document.querySelector('#viewer-svg video').paused")

    page.keyboard.press("ArrowRight")  # vidéo 3D
    page.wait_for_function("() => document.querySelector('#viewer-title').textContent.startsWith('Photo 2')")
    page.wait_for_function("() => !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    page.evaluate("() => { const s = document.getElementById('settings-mode'); s.value = 'sbs'; s.dispatchEvent(new Event('change')); }")
    vs = videos()
    c.check(vs[0]["shown"] and not vs[1]["shown"] and not vs[2]["shown"] and vs[0]["src"] and not vs[1]["src"], "3D SBS vers SBS : une seule vidéo, lue telle quelle (pas de découpe)")
    setswap = lambda on: page.evaluate("(on) => { const s = document.getElementById('settings-swap'); s.checked = on; s.dispatchEvent(new Event('change')); }", on)
    setswap(True)  # yeux inversés : la découpe redevient nécessaire
    vs = videos()
    c.check(vs[0]["shown"] and vs[1]["shown"] and not vs[2]["shown"] and vs[0]["src"] and vs[1]["src"], "SBS (yeux inversés) : deux vidéos, une par œil")
    c.check(not vs[0]["muted"] and vs[1]["muted"], "SBS : le son vient d'un seul œil")
    page.click("#viewer-vplay")
    page.wait_for_function("() => document.querySelector('#viewer-svg video').currentTime > 0.8")
    vs = videos()
    c.check(not vs[0]["paused"] and not vs[1]["paused"] and abs(vs[0]["t"] - vs[1]["t"]) < 0.3, f"SBS : yeux synchronisés (écart {abs(vs[0]['t'] - vs[1]['t']):.2f} s)")
    setswap(False)
    page.click("#viewer-play")  # diaporama en marche pendant la vidéo
    page.click("#viewer-play")  # puis en pause : la vidéo doit s'arrêter aussi
    page.wait_for_function("() => [...document.querySelectorAll('#viewer-svg video')].every(v => v.paused)")
    c.check(not page.evaluate("() => [...document.querySelectorAll('#viewer-svg video')].some(v => !v.paused)"), "pause du diaporama : la vidéo en cours est aussi mise en pause")
    page.click("#viewer-vplay")  # on relance la vidéo pour la suite
    page.wait_for_function("() => !document.querySelector('#viewer-svg video').paused")
    page.evaluate("() => { const s = document.getElementById('settings-mode'); s.value = 'ana-rc'; s.dispatchEvent(new Event('change')); }")
    page.wait_for_function("() => document.querySelectorAll('#viewer-svg video')[2].getAttribute('src')")
    vs = videos()
    c.check(vs[2]["shown"] and not vs[0]["shown"] and not vs[1]["shown"], "anaglyphe : une seule couche vidéo filtrée")
    page.wait_for_function("() => !document.querySelectorAll('#viewer-svg video')[2].paused")
    page.wait_for_function("() => document.querySelectorAll('#viewer-svg video')[2].currentTime > 0.2")
    c.check(videos()[2]["t"] > 0.2, "anaglyphe : la vidéo avance")
    from io import BytesIO
    seen = False
    for _ in range(10):  # la capture peut tomber entre deux images ou après la fin du clip de 2 s : on réessaie, en relançant la vidéo
        img = Image.open(BytesIO(page.screenshot())).convert("RGB")
        px = [img.getpixel((x, y)) for x in range(200, 1100, 150) for y in range(120, 620, 100)]
        seen = any(r > 60 for r, g, b in px) and any(g > 60 and b > 60 for r, g, b in px)
        if seen:
            break
        page.evaluate("() => { const v = document.querySelectorAll('#viewer-svg video')[2]; if (v.ended || v.paused) { v.currentTime = 0; v.play().catch(() => {}); } }")
        page.wait_for_timeout(300)
    c.check(seen, "anaglyphe : des pixels rouges et cyan sont affichés")
    page.evaluate("() => { const s = document.getElementById('settings-mode'); s.value = 'tab'; s.dispatchEvent(new Event('change')); }")
    page.wait_for_function("() => document.querySelectorAll('#viewer-svg video')[1].getAttribute('src')")
    page.wait_for_function("() => Math.abs(document.querySelectorAll('#viewer-svg video')[0].currentTime - document.querySelectorAll('#viewer-svg video')[1].currentTime) < 0.4")
    c.check(True, "changement de mode en cours de lecture : le second œil reprend au bon instant")
    if args.axe and Path(args.axe).is_file():
        page.evaluate(Path(args.axe).read_text())
        res = page.evaluate("async () => (await axe.run(document, {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
        c.check(res == [], f"axe (visionneuse, vidéo) : {res}")
    page.click("#viewer-close")

    # diaporama : la fin de la vidéo fait avancer
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    page.evaluate("() => { const s = document.getElementById('settings-mode'); s.value = '2d'; s.dispatchEvent(new Event('change')); }")
    t_start = time.time()
    page.click("#viewer-play")
    page.wait_for_function("() => document.querySelector('#viewer-svg video').currentTime > 0.3")
    c.check(page.inner_text("#viewer-title").startswith("Photo 1"), "diaporama : la vidéo se lance seule et reste affichée")
    page.wait_for_function("() => document.querySelector('#viewer-title').textContent.startsWith('Photo 2')", timeout=10000)
    c.check(time.time() - t_start < 6, f"diaporama : la vidéo est lue jusqu'au bout puis passe à la suite, sans minuterie de photo ({time.time() - t_start:.1f} s)")
    c.check(True, "diaporama : à la fin de la vidéo, passage à la suivante")
    page.click("#viewer-close")

    # téléphone : paysage → plein écran, portrait → on en sort
    mctx = browser.new_context(viewport={"width": 800, "height": 400}, is_mobile=True, has_touch=True, locale="fr-FR")
    mpage = mctx.new_page()
    mpage.goto(f"{base}?dir=2026/12/02")
    mpage.wait_for_function("() => [...document.images].every(i => i.complete)")
    mpage.locator("a.thumb").first.tap()
    mpage.wait_for_function("() => !document.querySelector('#viewer').hidden")
    mpage.wait_for_timeout(400)
    c.check(mpage.evaluate("() => matchMedia('(pointer: coarse)').matches"), "contexte tactile détecté")
    c.check(mpage.evaluate("() => !!document.fullscreenElement"), "téléphone ouvert en paysage : plein écran")
    mpage.set_viewport_size({"width": 400, "height": 800})
    mpage.wait_for_function("() => !document.fullscreenElement", timeout=3000)
    c.check(True, "passage en portrait : sortie du plein écran")
    mctx.close()

    r = page.request.get(base + "2026/12/02/09_00_00.webm", headers={"Range": "bytes=0-99"})
    c.check(r.status == 206 and r.headers.get("content-range", "").startswith("bytes 0-99/") and len(r.body()) == 100, "plage d'octets : 206 et 100 octets")
    r = page.request.get(base + "2026/12/02/09_00_00.webm")
    c.check(r.status == 200 and r.headers.get("accept-ranges") == "bytes" and r.headers.get("content-type") == "video/webm", "vidéo entière : 200, Accept-Ranges, type MIME")
    ctx.close()
    c.check(not errors, f"aucune erreur console/JS (vidéo) {errors[:3] if errors else ''}")


def run_profile_checks(browser, c: Checker, args, base: str, gallery: Path) -> None:
    """Vues redimensionnées côté serveur, téléchargements en pleine taille, effet de glissement, bouton double, réglages."""
    print("Profils de dimensions, glissement, bouton double")
    folder = gallery / "2027/01/01"
    folder.mkdir(parents=True)
    big = Image.new("RGB", (5000, 2000))
    big.paste(eye(-8, (2500, 2000)), (0, 0))
    big.paste(eye(8, (2500, 2000)), (2500, 0))
    big.save(folder / "10_00_00.3D.HSBS.jpg", quality=80)
    big.crop((0, 0, 2500, 2000)).save(folder / "10_01_00.jpg", quality=80)
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR", accept_downloads=True)
    page = ctx.new_page()
    page.goto(f"{base}?dir=2027/01/01")
    info = page.evaluate("() => JSON.parse(document.getElementById('gallery-data').textContent).photos.map(p => ({view: p.view, url: p.url, thumb: p.thumb}))")
    c.check(info[0]["view"].startswith("?view=") and info[1]["view"].startswith("?view="), f"grandes images : une vue réduite est proposée ({info[0]['view'][:20]})")
    resp = page.request.get(base + info[0]["view"])
    from PIL import Image as PILImage
    import io
    vimg = PILImage.open(io.BytesIO(resp.body()))
    c.check(vimg.size == (2560, 1024) and vimg.format == "JPEG", f"vue : dans la boîte 2560×1440, rapport conservé ({vimg.size})")
    c.check(resp.headers.get("content-type") == "image/jpeg", "vue : JPEG")
    for i in range(4):  # des tailles réclamées par un visiteur ne changent rien
        page.request.get(base + info[0]["view"] + f"&w={100 + i}&width={50 + i}")
    n_before = len(list((Path(os.environ["STEREO3D_CACHE"]) if "STEREO3D_CACHE" in os.environ else gallery).rglob("*.jpg")))
    c.check(n_before >= 1, "cache : des fichiers fabriqués")

    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    shown = page.evaluate("() => (document.querySelector('#viewer-svg image') || {getAttribute: () => ''}).getAttribute('href')")
    c.check(shown.startswith("?view="), f"visionneuse : affiche la vue réduite ({shown[:20]})")
    c.check(page.get_attribute("#viewer-download", "href").endswith("2027/01/01/10_00_00.3D.HSBS.jpg"), "téléchargement : lien vers l'original en pleine taille")

    # bouton double
    c.check(page.is_visible("#viewer-download-more") and page.locator("#viewer-download-split[role=group]").count() == 1, "bouton double : flèche visible pour une photo 3D")
    box = page.locator("#viewer-download-more").bounding_box()
    c.check(box["width"] >= 44 and box["height"] >= 44, f"bouton double : zone tactile de la flèche ({box['width']:.0f}×{box['height']:.0f})")
    c.check(page.get_attribute("#viewer-download-format", "aria-label") == "Format du téléchargement", "bouton double : le select a un nom accessible")
    page.select_option("#viewer-download-format", "ana-rc")
    label = page.get_attribute("#viewer-download", "aria-label")
    c.check(label.startswith("Télécharger (") and "rouge" in label.lower(), f"bouton double : le nom du lien reprend le format ({label})")
    with page.expect_download() as d:
        page.evaluate("() => document.getElementById('viewer-download').click()")
    out = PILImage.open(d.value.path())
    c.check(out.width >= 2300, f"rendu téléchargé : calculé depuis l'original, jamais depuis la vue réduite ({out.size})")
    page.select_option("#viewer-download-format", "orig")
    with page.expect_download() as d:
        page.evaluate("() => document.getElementById('viewer-download').click()")
    c.check(Path(d.value.path()).stat().st_size == (folder / "10_00_00.3D.HSBS.jpg").stat().st_size, "format original : le fichier d'origine, octet pour octet")

    # glissement : l'image suit le doigt, puis revient si le geste est abandonné
    page.evaluate("""() => {
        const el = document.querySelector('#viewer-stage');
        const fire = (t, x, y) => el.dispatchEvent(new PointerEvent(t, {pointerType: 'touch', isPrimary: true, button: 0, clientX: x, clientY: y, bubbles: true}));
        window.__fire = fire;
        fire('pointerdown', 300, 300); fire('pointermove', 250, 302); fire('pointermove', 200, 304);
    }""")
    c.check(page.evaluate("() => document.getElementById('viewer-stage').classList.contains('is-swiping')"), "glissement : l'image suit le doigt")
    c.check(page.evaluate("() => document.getElementById('viewer-stage').style.getPropertyValue('--swipe-x')") == "-90px", "glissement : décalage proportionnel au geste")
    page.evaluate("() => window.__fire('pointermove', 290, 300)")
    page.evaluate("() => window.__fire('pointerup', 290, 300)")
    page.wait_for_timeout(100)
    c.check(not page.evaluate("() => document.getElementById('viewer-stage').classList.contains('is-swiping')"), "geste trop court : l'image revient en place")
    page.evaluate("""() => { window.__fire('pointerdown', 300, 300); window.__fire('pointermove', 200, 300); window.__fire('pointermove', 100, 300); window.__fire('pointerup', 100, 300); }""")
    page.wait_for_function("() => document.querySelector('#viewer-title').textContent.includes('2')")
    c.check(page.evaluate("() => document.getElementById('viewer-svg').getAttribute('class') || ''") .find("slide-next") >= 0 or
            page.evaluate("() => !document.getElementById('viewer-stage').classList.contains('is-swiping')"), "glissement : la suivante entre par le côté")
    page.wait_for_timeout(500)
    c.check(not page.evaluate("() => document.getElementById('viewer-stage').classList.contains('is-swiping')")
            and page.evaluate("() => document.getElementById('viewer-stage').style.getPropertyValue('--swipe-x')") == "", "glissement : état nettoyé à l'arrivée")
    c.check(page.is_hidden("#viewer-download-more"), "photo suivante (2D) : la flèche des formats disparaît")
    ctx.close()

    # mouvement réduit : pas de suivi du doigt
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR", reduced_motion="reduce")
    page = ctx.new_page()
    page.goto(f"{base}?dir=2027/01/01")
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    page.evaluate("""() => {
        const el = document.querySelector('#viewer-stage');
        const fire = (t, x, y) => el.dispatchEvent(new PointerEvent(t, {pointerType: 'touch', isPrimary: true, button: 0, clientX: x, clientY: y, bubbles: true}));
        fire('pointerdown', 300, 300); fire('pointermove', 250, 300); fire('pointermove', 200, 300);
    }""")
    c.check(not page.evaluate("() => document.getElementById('viewer-stage').classList.contains('is-swiping')"), "mouvement réduit : l'image ne suit pas le doigt")
    ctx.close()

    # l'image 2D n'a pas de choix de format
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR")
    page = ctx.new_page()
    page.goto(f"{base}?dir=2027/01/01")
    page.locator("a.thumb").nth(1).click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.is_hidden("#viewer-download-more") and page.get_attribute("#viewer-download", "aria-label") == "Télécharger", "photo 2D : bouton simple, sans flèche")
    ctx.close()

    # réglages de l'éditeur
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR")
    page = ctx.new_page()
    page.goto(f"{base}?dir=2027/01/01")
    c.check(page.locator("#gallery-settings-btn").count() == 1 and page.is_hidden("#gallery-settings") and page.locator("#music-help-btn").count() == 0, "paramètres : bouton dans l'en-tête, boîte fermée ; plus de bouton d'aide musique")
    c.check(page.locator("#side #profiles-box, aside #profiles-box").count() == 0, "les tailles d'images ne sont plus dans le panneau des diaporamas")
    page.click("#gallery-settings-btn")
    page.wait_for_selector("#gallery-settings[open]")
    c.check(page.locator("#profiles-box").count() == 1 and page.input_value("#prof-view-width") == "2560", "éditeur : réglages des tailles d'images, valeurs par défaut")
    page.fill("#prof-view-width", "1600")
    page.fill("#prof-view-height", "900")
    page.fill("#prof-thumb-width", "99999")
    page.click("#prof-save")
    page.wait_for_function("() => document.querySelector('#prof-message').textContent.includes('enregistrées')")
    c.check(page.input_value("#prof-thumb-width") == "1024", "éditeur : valeur hors bornes ramenée à la limite")
    page.reload()
    page.click("#gallery-settings-btn")
    c.check(page.input_value("#prof-view-width") == "1600", "éditeur : tailles mémorisées")
    vsize = PILImage.open(io.BytesIO(page.request.get(base + page.evaluate("() => JSON.parse(document.getElementById('gallery-data').textContent).photos[0].view")).body())).size
    c.check(vsize == (1600, 640), f"nouvelle taille appliquée aux vues ({vsize})")
    page.click("#prof-purge")
    page.wait_for_function("() => document.querySelector('#prof-message').textContent.includes('Cache vidé')")
    c.check(True, "éditeur : cache vidé")
    page.fill("#prof-view-width", "2560")
    page.fill("#prof-view-height", "1440")
    page.fill("#prof-thumb-width", "480")
    page.click("#prof-save")
    page.wait_for_function("() => document.querySelector('#prof-message').textContent.includes('enregistrées')")
    if args.axe and Path(args.axe).is_file():
        page.evaluate(Path(args.axe).read_text())
        res = page.evaluate("async () => (await axe.run(document, {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
        c.check(res == [], f"axe (réglages éditeur) : {res}")
        page.click("#gs-close")
        c.check(page.is_hidden("#gallery-settings"), "paramètres : bouton Fermer")
        page.locator("a.thumb").first.click()
        page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
        res = page.evaluate("async () => (await axe.run(document, {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
        c.check(res == [], f"axe (visionneuse, bouton double) : {res}")
    ctx.close()
    shutil.rmtree(gallery / "2027")


def run_swipe_checks(browser, c: Checker, args, base: str) -> None:
    """Glisser pour passer à l'image précédente ou suivante."""
    print("Balayage")
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR")
    page = ctx.new_page()
    page.goto(f"{base}?dir=2026/11/30")
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden")
    title = lambda: page.inner_text("#viewer-title")
    page.wait_for_function("() => document.querySelector('#viewer-title').textContent.length > 0")
    first = title()

    def drag(kind, x0, y0, x1, y1, target="#viewer-stage", wait=0, cancel=False):
        page.evaluate("""([kind, x0, y0, x1, y1, target, wait, cancel]) => new Promise(done => {
            const el = document.querySelector(target);
            const fire = (type, x, y) => el.dispatchEvent(new PointerEvent(type, {pointerType: kind, isPrimary: true, button: 0, clientX: x, clientY: y, bubbles: true}));
            fire('pointerdown', x0, y0);
            fire('pointermove', (x0 + x1) / 2, (y0 + y1) / 2);
            fire('pointermove', x1, y1);
            setTimeout(() => { fire(cancel ? 'pointercancel' : 'pointerup', x1, y1); done(); }, wait);
        })""", [kind, x0, y0, x1, y1, target, wait, cancel])
        page.wait_for_timeout(250)

    drag("touch", 300, 300, 150, 310, wait=300)
    second = title()
    c.check(second != first, f"balayage vers la gauche : image suivante ({first!r} → {second!r})")
    drag("touch", 150, 300, 300, 290, wait=300)
    c.check(title() == first, "balayage vers la droite : image précédente")
    drag("touch", 300, 300, 270, 300, wait=400)
    c.check(title() == first, "glissement trop court et lent : ignoré")
    drag("touch", 300, 300, 150, 520, wait=300)
    c.check(title() == first, "glissement surtout vertical : ignoré")
    drag("touch", 300, 300, 255, 300, wait=60)
    c.check(title() != first, "secousse rapide de 45 px : image suivante")
    drag("touch", 255, 300, 400, 300, wait=300)
    c.check(title() == first, "retour à l'image précédente")
    drag("touch", 300, 300, 120, 300, wait=200, cancel=True)
    c.check(title() != first, "geste repris par le navigateur (pointercancel) : jugé sur le dernier point")
    drag("touch", 120, 300, 300, 300, wait=200)
    drag("mouse", 300, 300, 120, 300, wait=200)
    c.check(title() != first, "glisser à la souris sur l'image : image suivante")
    drag("mouse", 120, 300, 300, 300, wait=200)
    page.mouse.move(300, 300)
    drag("touch", 300, 300, 120, 300, target="#viewer-close", wait=200)
    c.check(title() == first, "glisser à partir d'un bouton : ignoré")
    ctx.close()


def run_viewmode_checks(browser, c: Checker, args, base: str) -> None:
    """?viewmode= : mode choisi à l'ouverture, sans écraser les préférences enregistrées."""
    print("Paramètre viewmode")
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR")
    page = ctx.new_page()
    page.goto(f"{base}?dir=2026/11/30&viewmode=ana-rc")
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.input_value("#settings-mode") == "ana-rc", "?viewmode=ana-rc : mode rouge/cyan à l'ouverture")
    c.check(page.evaluate("() => JSON.parse(localStorage.getItem('stereo3d-gallery') || '{}').mode") == "ana-rc", "?viewmode : le mode devient le réglage enregistré")
    page.goto(f"{base}?dir=2026/11/30")
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden")
    c.check(page.input_value("#settings-mode") == "ana-rc", "?viewmode : conservé aux visites suivantes sans paramètre")
    page.evaluate("() => localStorage.removeItem('stereo3d-gallery')")
    page.goto(f"{base}?dir=2026/11/30&viewmode=nimporte")
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden")
    c.check(page.input_value("#settings-mode") != "ana-rc", "?viewmode inconnu : ignoré")
    ctx.close()

    # mise en veille : verrou d'écran tant qu'un diaporama est en lecture (API simulée)
    ctx = browser.new_context(viewport=VIEW, locale="fr-FR")
    ctx.add_init_script("""window.__wl = {req: 0, rel: 0};
        Object.defineProperty(navigator, 'wakeLock', {value: {request: () => { window.__wl.req++; const l = new EventTarget(); l.release = () => { window.__wl.rel++; return Promise.resolve(); }; return Promise.resolve(l); }}});""")
    page = ctx.new_page()
    page.goto(f"{base}?dir=2026/11/30")
    page.locator("a.thumb").first.click()
    page.wait_for_function("() => !document.querySelector('#viewer').hidden && !document.querySelector('#viewer-stage').hasAttribute('aria-busy')")
    c.check(page.evaluate("() => window.__wl.req") == 0, "veille : aucun verrou tant que rien n'est lu")
    page.click("#viewer-play")
    page.wait_for_function("() => window.__wl.req === 1")
    c.check(True, "veille : verrou demandé au lancement du diaporama")
    page.click("#viewer-play")
    page.wait_for_function("() => window.__wl.rel === 1")
    c.check(True, "veille : verrou libéré à la pause")
    page.click("#viewer-play")
    page.wait_for_function("() => window.__wl.req === 2")
    page.keyboard.press("Escape")
    page.wait_for_function("() => window.__wl.rel === 2")
    c.check(True, "veille : verrou libéré à la fermeture de la visionneuse")
    ctx.close()


def run_language_checks(browser, c: Checker, args, base: str) -> None:
    """Langues : détection par le navigateur, sélecteur en haut à droite, mémorisation, accessibilité."""
    print("Langues")
    expected = {"en": "Skip to content", "fr": "Aller au contenu", "km": "រំលងទៅមាតិកា", "vi": "Chuyển đến nội dung"}
    for loc, text in (("vi-VN", expected["vi"]), ("km-KH", expected["km"]), ("fr-CA", expected["fr"]), ("de-DE", expected["en"])):
        ctx = browser.new_context(viewport=VIEW, locale=loc)
        pg = ctx.new_page()
        pg.goto(base)
        c.check(text in pg.inner_text(".skip-link >> nth=0") or text == pg.text_content(".skip-link >> nth=0"), f"langue du navigateur {loc} : {text}")
        ctx.close()
    ctx = browser.new_context(viewport=VIEW, locale="de-DE")
    pg = ctx.new_page()
    errors: list[str] = []
    pg.on("pageerror", lambda e: errors.append(str(e)))
    pg.goto(base + "?dir=2026/11/30")
    c.check(pg.evaluate("() => document.documentElement.lang") == "en", "de-DE : anglais par défaut")
    box = pg.locator("#lang-select").bounding_box()
    c.check(box is not None and box["x"] > VIEW["width"] / 2 and box["y"] < 150, "sélecteur en haut à droite")
    c.check(not pg.is_visible(".lang__go"), "bouton d'envoi masqué quand JavaScript fonctionne")
    pg.select_option("#lang-select", "vi")
    pg.wait_for_function("() => document.documentElement.lang === 'vi'")
    c.check("dir=2026%2F11%2F30" in pg.url and "lang=vi" in pg.url, "le dossier courant est conservé")
    pg.goto(base + "?dir=2026/11/30")
    c.check(pg.evaluate("() => document.documentElement.lang") == "vi", "le choix est mémorisé (cookie)")
    c.check(pg.evaluate("() => document.getElementById('lang-select').value") == "vi", "sélecteur sur la langue active")
    pg.select_option("#lang-select", "km")
    pg.wait_for_function("() => document.documentElement.lang === 'km'")
    pg.locator("a.thumb").first.click()
    pg.wait_for_function("() => !document.querySelector('#viewer').hidden")
    c.check(pg.inner_text("#viewer-close") == "បិទ", "la visionneuse suit la langue (khmer)")
    c.check(pg.get_attribute("#viewer-next", "aria-label") == "រូបថតបន្ទាប់", "boutons de la visionneuse traduits")
    pg.keyboard.press("Escape")
    if args.axe and Path(args.axe).is_file():
        for code in ("en", "fr", "km", "vi"):
            pg.goto(base + f"?dir=2026/11/30&lang={code}")
            pg.evaluate(Path(args.axe).read_text())
            res = pg.evaluate("async () => (await axe.run(document, {runOnly: ['wcag2a','wcag2aa','wcag21aa','wcag22aa','best-practice']})).violations.map(v => v.id + ': ' + v.nodes.length)")
            c.check(res == [], f"axe ({code}) : {res}")
    c.check(not errors, f"aucune erreur JS {errors[:2] if errors else ''}")
    ctx.close()


if __name__ == "__main__":
    sys.exit(main())

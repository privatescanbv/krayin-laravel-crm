"""One-off: inventory bundler mockup assets and visual markers."""
import re
import json
from pathlib import Path

UUID = r"[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}"


def get_manifest_json(text: str) -> str:
    idx = text.find('type="__bundler/manifest"')
    if idx < 0:
        return ""
    start = text.find("{", idx)
    end = text.find("</script>", start)
    return text[start:end].strip()


def get_template(text: str) -> str:
    idx = text.find('type="__bundler/template"')
    if idx < 0:
        return ""
    # template is a JS string literal starting after >
    gt = text.find(">", idx)
    # skip whitespace/newline then quote
    i = gt + 1
    while i < len(text) and text[i] in " \r\n":
        i += 1
    if i >= len(text) or text[i] != '"':
        return text[idx : idx + 800000]
    i += 1
    # read until unescaped closing quote before </script> — too heavy; take chunk
    end = text.find("</script>", i)
    raw = text[i:end]
    # unescape common JS string escapes enough for search
    return (
        raw.replace("\\n", "\n")
        .replace("\\u002F", "/")
        .replace('\\"', '"')
        .replace("\\/", "/")
    )


def analyze(path: Path) -> None:
    text = path.read_text(encoding="utf-8", errors="replace")
    print(f"\n=== {path.name} ===")

    po = re.search(
        r'<script type="__bundler/page_order">\s*(.*?)\s*</script>', text, re.S
    )
    if po:
        try:
            print("page_order:", json.loads(po.group(1)))
        except Exception as e:
            print("page_order parse err", e, po.group(1)[:200])

    man = get_manifest_json(text)
    entries = re.findall(rf'"({UUID})":\{{"mime":"([^"]+)"', man)
    by_mime: dict[str, list[str]] = {}
    for uuid, mime in entries:
        by_mime.setdefault(mime, []).append(uuid)
    print(f"assets: {len(entries)}")
    for mime, uuids in sorted(by_mime.items(), key=lambda x: (-len(x[1]), x[0])):
        print(f"  {mime}: {len(uuids)}")
        if mime.startswith("image/"):
            for u in uuids:
                print(f"    {u}")

    tmpl = get_template(text)
    print(f"template chars: {len(tmpl)}")

    # img tags
    imgs = re.findall(
        rf'<img[^>]*src="({UUID})"[^>]*(?:alt="([^"]*)")?', tmpl
    )
    imgs2 = re.findall(
        rf'src="({UUID})"[^>]*alt="([^"]*)"', tmpl
    )
    print(f"img-ish matches: {len(imgs)} / alt-src {len(imgs2)}")
    seen = set()
    for u, alt in imgs + imgs2:
        key = (u, alt)
        if key in seen:
            continue
        seen.add(key)
        mime = next((m for uuids, m in ((v, k) for k, v in by_mime.items() for _ in [])), None)
        # lookup mime
        m = None
        for mm, uu in by_mime.items():
            if u in uu:
                m = mm
                break
        print(f"  IMG {u}  mime={m}  alt={alt!r}")

    # background-image / url(uuid)
    urls = sorted(set(re.findall(rf"url\((?:\"|')?({UUID})", tmpl)))
    print(f"url(uuid) refs: {len(urls)}")
    for u in urls:
        m = None
        for mm, uu in by_mime.items():
            if u in uu:
                m = mm
                break
        if m and m.startswith("image/") and m != "image/svg+xml":
            print(f"  BG-PHOTO {u} {m}")
        elif m and m.startswith("image/"):
            print(f"  BG-SVG {u}")
        elif m and "font" in m:
            print(f"  FONT {u} {m}")
        else:
            print(f"  URL {u} {m}")

    # screen flags / section markers
    for pat in [
        r"isOverzicht",
        r"isAccount",
        r"isAfspraken",
        r"isBerichten",
        r"isBestanden",
        r"isZorg",
        r"isLogin",
        r"isOnboarding",
        r"isHelp",
        r"isToegankelijkheid",
        r"isDossier",
        r"isMachtig",
        r"isVragen",
        r"isFactuur",
        r"isUitslag",
        r"emptyState",
        r"leeg",
        r"geen ",
        r"hero",
        r"object-fit",
        r"background-image",
        r"scrim",
        r"photo",
        r"F3F3F0",
        r"FAF9F5",
        r"porcelain",
        r"border-radius:28px",
        r"border-radius:22px",
        r"border-radius:20px",
        r"border-radius:16px",
        r"font-size:40px",
        r"font-size:22px",
        r"box-shadow",
    ]:
        n = len(re.findall(pat, tmpl, re.I))
        if n:
            print(f"  marker {pat!r}: {n}")

    # data-tour sections
    tours = sorted(set(re.findall(r'data-tour="([a-z0-9-]+)"', tmpl)))
    print("data-tour:", tours)

    # isX screen flags
    flags = sorted(set(re.findall(r"\bis([A-Z][A-Za-z0-9]+)\b", tmpl)))
    print("is* flags:", flags)

    # empty state snippets
    for m in re.finditer(r".{0,80}(geen |leeg|empty|Nog geen|niets te).{0,120}", tmpl, re.I):
        s = " ".join(m.group(0).split())
        if len(s) > 40:
            print("  empty-ish:", s[:200])


for p in [
    Path(r"C:\Users\KMD\Downloads\patient_desktop.html"),
    Path(r"C:\Users\KMD\Downloads\patient_mobile.html"),
]:
    analyze(p)

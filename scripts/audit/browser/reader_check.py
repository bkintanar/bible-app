#!/usr/bin/env python3
"""End-to-end check of the reader's interactive features in headless Chrome (no dependencies:
plain W3C WebDriver over HTTP + Chrome DevTools for touch). Runs against PRODUCTION, read-only
except for the reader's own localStorage in a throwaway browser profile.

    V=$(google-chrome --version | grep -oE '[0-9.]+$')
    npx --yes @puppeteer/browsers@2.10.5 install chromedriver@$V --path /tmp/cd
    python3 scripts/audit/browser/reader_check.py /tmp/cd/chromedriver/linux-$V/chromedriver-linux64/chromedriver /tmp/out

Covers: selector open/pick/Escape/focus return, arrow keys (also blocked while the selector is
open), pinch resizing and persistence, dark mode, Strong's off by default + toggle + popover, book title and
colophon, verse selection and highlights, in-chapter search focus and results,
touch swipes, printing (WebDriver Print -> PDF page count), and the PWA (installable, offline page). Screenshots land in <out>.
"""
import base64, json, socket, subprocess, sys, threading, time, urllib.request

CD = sys.argv[1]; OUT = sys.argv[2]; BASE = 'https://bible.b8.co.nz'
proc = subprocess.Popen([CD, '--port=9515'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
time.sleep(1.5)

class Network:
    """The browser's only way out: a CONNECT proxy that can be cut. DevTools' offline emulation covers
    the page but not its service worker, whose fetch would still succeed."""
    def __init__(self):
        self.online, self.open = True, set()
        self.server = socket.create_server(('127.0.0.1', 0))
        self.port = self.server.getsockname()[1]
        threading.Thread(target=self.accept, daemon=True).start()

    def accept(self):
        while True:
            client = self.server.accept()[0]
            threading.Thread(target=self.tunnel, args=(client,), daemon=True).start()

    def tunnel(self, client):
        upstream = None
        self.open.add(client)
        try:
            head = b''
            while b'\r\n\r\n' not in head:
                chunk = client.recv(4096)
                if not chunk: return
                head += chunk
            method, target = head.split()[:2]
            if method != b'CONNECT' or not self.online: return
            host, port = target.decode().rsplit(':', 1)
            upstream = socket.create_connection((host, int(port)), timeout=20); upstream.settimeout(None)
            self.open.add(upstream)
            if not self.online: return
            client.sendall(b'HTTP/1.1 200 OK\r\n\r\n')
            threading.Thread(target=self.pipe, args=(upstream, client), daemon=True).start()
            self.pipe(client, upstream)
        except OSError:
            pass
        finally:
            self.close(client, upstream)

    def pipe(self, source, sink):
        try:
            while data := source.recv(65536): sink.sendall(data)
        except OSError:
            pass
        finally:
            self.close(source, sink)

    def close(self, *sockets):
        for s in filter(None, sockets):
            self.open.discard(s)
            try: s.shutdown(socket.SHUT_RDWR)
            except OSError: pass
            s.close()

    def cut(self):
        self.online = False
        self.close(*list(self.open))

    def restore(self):
        self.online = True

network = Network()

def call(method, path, body=None):
    req = urllib.request.Request('http://127.0.0.1:9515' + path, method=method,
                                 data=json.dumps(body).encode() if body is not None else None,
                                 headers={'Content-Type': 'application/json'})
    with urllib.request.urlopen(req, timeout=60) as r:
        return json.loads(r.read())['value']

results = []
def check(name, ok, detail=''):
    results.append((name, bool(ok), detail)); print(('PASS ' if ok else 'FAIL ') + name + (f'  [{detail}]' if detail else ''), flush=True)

try:
    sid = call('POST', '/session', {'capabilities': {'alwaysMatch': {'browserName': 'chrome', 'goog:chromeOptions': {
        'args': ['--headless=new', '--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage', '--window-size=1280,900',
                 f'--proxy-server=http://127.0.0.1:{network.port}']}}}})['sessionId']
    S = f'/session/{sid}'
    js = lambda script, *args: call('POST', f'{S}/execute/sync', {'script': script, 'args': list(args)})
    jsa = lambda script: call('POST', f'{S}/execute/async', {'script': script, 'args': []})
    go = lambda url: call('POST', f'{S}/url', {'url': BASE + url})
    find = lambda css: call('POST', f'{S}/element', {'using': 'css selector', 'value': css})
    EL = 'element-6066-11e4-a52e-4f735466cecf'
    click = lambda css: call('POST', f"{S}/element/{find(css)[EL]}/click", {})
    keys = lambda text: call('POST', f'{S}/actions', {'actions': [{'type': 'key', 'id': 'kb', 'actions':
        [a for ch in text for a in ({'type': 'keyDown', 'value': ch}, {'type': 'keyUp', 'value': ch})]}]})
    shot = lambda name: open(f'{OUT}/{name}.png', 'wb').write(base64.b64decode(call('GET', f'{S}/screenshot')))
    wait = lambda cond, t=8: next((True for _ in range(int(t / 0.25)) if (js('return ' + cond) or time.sleep(0.25))), False)

    go('/books/Gen/chapters/1'); time.sleep(1.5)
    js("localStorage.clear(); document.documentElement.classList.remove('dark'); document.documentElement.removeAttribute('data-font-size');")
    go('/books/Gen/chapters/1'); time.sleep(1.5)
    check('page loads with Livewire + Alpine', js('return !!window.Livewire && !!window.Alpine'))
    shot('01-gen1-light')

    # Book chooser
    click('h1 button'); wait("document.querySelector('[role=dialog]').getClientRects().length > 0")
    check('selector opens', js("return document.querySelector('[role=dialog]').getClientRects().length > 0"))
    time.sleep(0.4)
    check('focus moves into the dialog', js("return document.querySelector('[role=dialog]').contains(document.activeElement)"))
    js("[...document.querySelectorAll('[role=dialog] button')].find(b => b.textContent.trim() === 'Exodus').click()"); time.sleep(0.5)
    n = js("return [...document.querySelectorAll('[role=dialog] a[href*=\"/books/Exod/chapters/\"]')].filter(a => a.offsetParent !== null).length")
    check('picking Exodus lists its 40 chapters as links', n == 40, f'{n} links')
    shot('02-selector-exodus')
    keys(''); time.sleep(1.0)  # ArrowRight while the selector is open
    check('arrow keys do not change chapter while the selector is open', js('return location.pathname') == '/books/Gen/chapters/1', js('return location.pathname'))
    keys(''); time.sleep(0.6)  # Escape
    check('Escape closes the selector', js("return document.querySelector('[role=dialog]').getClientRects().length === 0"))
    check('focus returns to the chapter heading', js("return document.activeElement === document.querySelector('h1 button')"),
          js("return document.activeElement && (document.activeElement.tagName + ' ' + (document.activeElement.textContent||'').trim().slice(0,30))"))

    # Dark mode
    click('button[aria-label="Toggle dark mode"]'); time.sleep(0.3)
    check('dark mode toggles', js("return document.documentElement.classList.contains('dark')"))
    shot('03-gen1-dark')
    click('button[aria-label="Toggle dark mode"]'); time.sleep(0.3)

    # Strong's numbers: off for a new visitor (OD-3); the toggle turns them on (a Livewire round-trip)
    off = js("return document.querySelectorAll('.page-current .strong-word').length")
    pressed = js('return document.querySelector(\'button[aria-label^="Strong"]\').getAttribute("aria-pressed")')
    check("Strong's numbers are off for a new visitor", off == 0 and pressed == 'false', f'{off} words, aria-pressed={pressed}')
    click('button[aria-label^="Strong"]'); wait("document.querySelectorAll('.page-current .strong-word').length > 0", 10)
    check("the Strong's toggle turns them on", js("return document.querySelectorAll('.page-current .strong-word').length") > 0)

    # Strong's popover
    js("document.querySelector('.page-current .strong-word[data-strongs]').click()"); time.sleep(0.3)
    pop = js("const p = document.getElementById('strongs-popover'); return p && !p.hidden ? p.textContent : null")
    check("tapping a word shows its Strong's number", pop and "Strong's" in pop, str(pop))
    shot('04-strongs-popover')
    keys(''); time.sleep(0.2)
    check('Escape hides the popover', js("return document.getElementById('strongs-popover').hidden"))
    click('button[aria-label^="Strong"]')
    wait("!document.querySelector('.page-current .strong-word')")

    # In-chapter search box
    header_height = "return document.querySelector('button[aria-label=\"Search\"]').closest('nav').getBoundingClientRect().height"
    normal_height = js(header_height)
    click('button[aria-label="Search"]'); time.sleep(0.4)
    check('search box opens with focus', js("return document.activeElement && document.activeElement.getAttribute('aria-label') === 'Search the Bible'"))
    check('opening the search box keeps the header height', js(header_height) == normal_height)
    keys(''); time.sleep(0.4)
    check('Escape closes the search box and focus returns to its button', js("return document.activeElement === document.querySelector('button[aria-label=\"Search\"]')"))
    click('button[aria-label="Search"]'); time.sleep(0.4)
    keys('let there be light'); wait("document.body.innerText.includes('results for')", 10)
    check('in-chapter search returns results', js("return document.body.innerText.includes('results for')"))
    shot('05-search-results')

    # Arrow keys
    go('/books/Gen/chapters/1'); time.sleep(1.5)
    js("document.activeElement && document.activeElement.blur()")
    keys(''); time.sleep(1.2)  # ArrowLeft: Gen 1 has no previous chapter
    check('ArrowLeft on Gen 1 stays put', js('return location.pathname') == '/books/Gen/chapters/1')
    keys(''); wait("location.pathname === '/books/Gen/chapters/2'", 8)  # ArrowRight
    check('ArrowRight goes to Gen 2', js('return location.pathname') == '/books/Gen/chapters/2', js('return location.pathname'))

    # Swipe (real touch events through Chrome DevTools): left swipe = next chapter, right = previous
    cdp = lambda cmd, params: call('POST', f'{S}/goog/cdp/execute', {'cmd': cmd, 'params': params})
    def swipe(x0, x1, y=420, steps=8):
        cdp('Input.dispatchTouchEvent', {'type': 'touchStart', 'touchPoints': [{'x': x0, 'y': y}]})
        for i in range(1, steps + 1):
            cdp('Input.dispatchTouchEvent', {'type': 'touchMove', 'touchPoints': [{'x': x0 + (x1 - x0) * i / steps, 'y': y}]}); time.sleep(0.02)
        cdp('Input.dispatchTouchEvent', {'type': 'touchEnd', 'touchPoints': []})
    go('/books/Gen/chapters/2'); time.sleep(1.5)
    swipe(1000, 250); wait("location.pathname === '/books/Gen/chapters/3'", 8)
    check('swiping left turns to the next chapter', js('return location.pathname') == '/books/Gen/chapters/3', js('return location.pathname'))
    time.sleep(1.0); swipe(250, 1000); wait("location.pathname === '/books/Gen/chapters/2'", 8)
    check('swiping right turns back', js('return location.pathname') == '/books/Gen/chapters/2', js('return location.pathname'))
    swipe(600, 560); time.sleep(1.2)
    check('a short drag does not turn the page', js('return location.pathname') == '/books/Gen/chapters/2')

    # Pinch both ways and verify the browser viewport scale stays constant.
    def pinch(start, end):
        def dispatch(event, distance=None):
            points = [] if distance is None else [
                {'id': i, 'x': 180 + sign * distance / 2, 'y': 300}
                for i, sign in enumerate((-1, 1))
            ]
            cdp('Input.dispatchTouchEvent', {'type': event, 'touchPoints': points})
        dispatch('touchStart', start)
        for i in range(1, 6):
            dispatch('touchMove', start + (end - start) * i / 5)
        dispatch('touchEnd')

    go('/books/Gen/chapters/1'); time.sleep(1.2)
    scale = js('return visualViewport.scale')
    before = js("return parseFloat(getComputedStyle(document.querySelector('.page-current .reader-text')).fontSize)")
    pinch(100, 128)
    after = js("return parseFloat(getComputedStyle(document.querySelector('.page-current .reader-text')).fontSize)")
    check('spreading two fingers enlarges the text', after > before, f'{before}px -> {after}px')
    go('/books/Gen/chapters/1'); time.sleep(1.5)
    kept = js("return [document.documentElement.getAttribute('data-font-size'), parseFloat(getComputedStyle(document.querySelector('.page-current .reader-text')).fontSize)]")
    check('text size survives a reload', kept[0] == 'lg' and kept[1] == after, str(kept))
    pinch(128, 100)
    check('pinching inward restores the default text size', js("return document.documentElement.getAttribute('data-font-size')") == 'base')

    check('pinching leaves the viewport scale and chapter unchanged', js('return [visualViewport.scale, location.pathname]') == [scale, '/books/Gen/chapters/1'])

    # Verse actions: selection stays in chapter order and highlights survive a reload.
    cdp('Emulation.setDeviceMetricsOverride', {'width': 320, 'height': 640, 'deviceScaleFactor': 1, 'mobile': True})
    go('/books/Gen/chapters/3')
    wait("document.getElementById('verse-1')?.getAttribute('role') === 'button'")
    reading_height = js("return document.getElementById('main').getBoundingClientRect().height")
    click('#verse-2'); click('#verse-1')
    check('multiple verses can be selected', js("return document.querySelector('[data-verse-count]').textContent") == '2 verses selected')
    check('the floating toolbar does not resize the reader', js(
        "return document.getElementById('main').getBoundingClientRect().height") == reading_height)
    click('[aria-label="Highlight pink"]')
    check('saving a highlight leaves no visible confirmation', js(
        "return document.querySelector('[data-verse-status]').textContent === 'Highlight saved on this device.'"
        " && document.querySelector('[data-verse-feedback]').textContent === '';"))
    go('/books/Gen/chapters/3')
    check('highlights survive a reload', wait("document.querySelectorAll('.page-current [data-verse-colour=pink]').length === 2"))
    click('#verse-1')
    check('highlight removal is visible on a narrow phone', js(
        "const b = document.querySelector('[data-verse-action=remove]'), r = b.getBoundingClientRect();"
        " const bar = document.querySelector('[data-verse-toolbar]').getBoundingClientRect();"
        " return innerWidth === 320 && r.height >= 44 && r.left >= 0 && r.right <= visualViewport.width"
        " && r.top >= 0 && r.bottom <= visualViewport.height && bar.bottom <= visualViewport.height;"))
    check('the last verse scrolls clear of the floating toolbar', wait(
        "(() => { const scroller = document.querySelector('.chapter-touch-area');"
        " scroller.scrollTo({top: scroller.scrollHeight, behavior: 'instant'});"
        " return document.getElementById('verse-24').getBoundingClientRect().bottom"
        " <= document.querySelector('[data-verse-toolbar]').getBoundingClientRect().top; })()"))
    click('[data-verse-action=remove]')
    check('removing a highlight affects only the selected verse', js(
        "return !document.getElementById('verse-1').dataset.verseColour && document.getElementById('verse-2').dataset.verseColour === 'pink'"))
    check('removal is announced without a visible confirmation', js(
        "return document.querySelector('[data-verse-status]').textContent === 'Highlight removed.'"
        " && document.querySelector('[data-verse-feedback]').textContent === '';"))
    check('the old-style numeral font loads', jsa(
        "const done = arguments[0]; document.fonts.ready.then(() => done("
        "[...document.fonts].some(font => font.family.includes('Chapter Numerals') && font.status === 'loaded')"
        " && getComputedStyle(document.querySelector('.page-current .chapter-number')).fontVariantNumeric === 'oldstyle-nums'));"))
    cdp('Emulation.clearDeviceMetricsOverride', {})

    # Print (WebDriver Print Page -> PDF)
    go('/books/Matt/chapters/5'); time.sleep(1.5)
    pdf = base64.b64decode(call('POST', f'{S}/print', {'background': False}))
    open(f'{OUT}/matt5.pdf', 'wb').write(pdf)
    pages = pdf.count(b'/Type /Page') - pdf.count(b'/Type /Pages')
    check('printing Matt 5 gives the whole chapter (several pages)', pages >= 3, f'{pages} pages')

    # Book title and colophon (OD-9): shown, and outside every verse
    go('/books/Phlm/chapters/1'); time.sleep(1.5)
    check("Philemon 1 shows the book's title above verse 1", js(
        "const t = document.querySelector('.page-current .book-title'), v = document.getElementById('verse-1');"
        " return !!t && t.getClientRects().length > 0 && !!(t.compareDocumentPosition(v) & Node.DOCUMENT_POSITION_FOLLOWING)"))
    check('and its colophon after the last verse, outside it, in italic', js(
        "const c = document.querySelector('.page-current .colophon'), v = document.getElementById('verse-25');"
        " return !!c && c.getClientRects().length > 0 && !v.contains(c)"
        " && !!(v.compareDocumentPosition(c) & Node.DOCUMENT_POSITION_FOLLOWING) && getComputedStyle(c).fontStyle === 'italic'"))
    js("document.querySelector('.page-current .colophon').scrollIntoView()"); time.sleep(0.3); shot('07-phlm-colophon')
    go('/books/Rom/chapters/16'); time.sleep(1.5)
    st = js("const e = document.querySelector('.page-current .colophon em'); return e && [e.textContent, getComputedStyle(e).fontStyle]")
    check('a supplied word in a colophon is set in roman (Rom 16 "and sent")', st == ['and sent', 'normal'], str(st))

    # Phone width (375 px): nothing may scroll sideways
    call('POST', f'{S}/window/rect', {'width': 375, 'height': 812})
    for path in ('/books/Gen/chapters/1', '/books/Phlm/chapters/1', '/books/Ps/chapters/119', '/searches?q=love', '/login', '/books/Nope/chapters/1'):
        go(path); time.sleep(1.2)
        w = js('return [document.documentElement.scrollWidth, document.documentElement.clientWidth]')
        check(f'no horizontal scroll at 375 px: {path}', w[0] <= w[1], f'{w[0]} > {w[1]}' if w[0] > w[1] else '')
    go('/books/Gen/chapters/1'); time.sleep(1.2); shot('06-gen1-375px')

    # PWA: installable, and the last chapter readable with no network
    go('/books/Gen/chapters/2'); time.sleep(1.2)
    wait("window.__sw || (navigator.serviceWorker.ready.then(() => window.__sw = true), false)")
    wait('!!navigator.serviceWorker.controller')
    check('the service worker controls the page', js('return !!navigator.serviceWorker.controller'))
    errors = cdp('Page.getInstallabilityErrors', {}).get('installabilityErrors')
    # Headless Chrome always runs in an incognito-like profile, which is never installable itself.
    errors = [e['errorId'] for e in errors if e['errorId'] != 'in-incognito']
    check('Chrome finds no installability errors', errors == [], str(errors))
    network.cut()
    go('/books/Exod/chapters/1'); time.sleep(0.5)
    page = js("return [document.title, document.body.innerText]")
    check('offline, the last chapter read is shown', page[0] == 'Bible offline' and 'the heavens and the earth were finished' in page[1], page[0])
    shot('08-offline')
    network.restore()
    go('/books/Exod/chapters/1'); time.sleep(1.0)
    check('back online, the live page loads', js("return !!document.getElementById('verse-1')"))

    call('DELETE', S)
finally:
    proc.terminate()
print(f"\n{sum(ok for _, ok, _ in results)}/{len(results)} checks passed")

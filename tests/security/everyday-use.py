#!/usr/bin/env python3
"""Usage courant, comme une personne qui clique partout et remplit mal les formulaires.

1. liens : avec un compte limité, chaque lien proposé par les pages du plugin s'ouvre. Un lien vers une
   page refusée (403) ou introuvable (404) n'aurait pas dû être affiché.
2. formulaires : chaque formulaire d'ajout reçoit des textes trop longs, des nombres énormes et des dates
   impossibles, puis deux fois la même saisie ordinaire (double clic, doublon) : jamais d'erreur 500, jamais
   de fiche ni de message au nom « N/A ».

Sans navigateur (requêtes HTTP en parallèle) : environ une minute. Écrit dans la base : instance jetable.

Usage : everyday-use.py <url> links|forms <compte:mot de passe>
"""
import concurrent.futures
import http.cookiejar
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser

FRONT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'front')
PLUGIN = '/plugins/grcmanager/front/'
WORKERS = 6
# Fiches ouvertes par page et par type : un catalogue en propose des centaines, toutes soumises à la même règle.
RECORDS = 3
# Envois de courriels et fichiers volumineux : ouverts par d'autres contrôles.
SKIP = re.compile(r'logout|\.(export|pdf|csv|ics|public|download|send)\.php|document\.send|[?&](delete|purge|lang)=')
NOT_OFFERED = re.compile(r'N/A|%[sd]\b')


class Page(HTMLParser):
    """Liens, onglets et formulaires d'une page."""

    def __init__(self, text):
        super().__init__(convert_charrefs=True)
        self.links, self.tabs, self.forms, self.form, self.select = [], [], [], None, None
        self.feed(text)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'a' and a.get('href'):
            self.links.append(a['href'])
            if a.get('data-glpi-ajax-content'):
                self.tabs.append(a['data-glpi-ajax-content'])
        elif tag == 'form' and not self.in_record():
            self.form = {'id': a.get('id'), 'fields': {}, 'add': False}
            self.forms.append(self.form)
        elif tag in ('select', 'textarea', 'input', 'button') and a.get('name') and 'disabled' not in a:
            # Champ placé hors du formulaire, rattaché par son attribut « form ».
            form = next((f for f in self.forms if f['id'] and f['id'] == a.get('form')), self.form)
            if form is not None:
                self.field(tag, a, form)
        elif tag == 'option' and self.select:
            fields, name = self.select
            kept = fields.get(name, ('select', ''))[1]
            # Premier choix non vide : la valeur la plus courante d'un clic.
            fields[name] = ('select', kept if kept not in ('', '0') else a.get('value') or '')

    def field(self, tag, a, form):
        name, kind = a['name'], a.get('type', 'text')
        if tag == 'select':
            self.select = (form['fields'], name)
        elif tag == 'textarea':
            form['fields'][name] = ('text', '')
        elif name == 'add':
            form['add'] = True
        elif tag == 'input' and kind not in ('submit', 'button', 'file', 'checkbox', 'radio'):
            form['fields'][name] = (self.kind(kind, a), a.get('value') or '')

    def handle_endtag(self, tag):
        if tag == 'form' and not self.in_record():
            self.form = None
        elif tag == 'select':
            self.select = None

    def in_record(self):
        """Fiche de GLPI : le formulaire des actions est imbriqué dans le sien, dont il fermerait la balise."""
        return self.form is not None and self.form['id'] == 'main-form'

    @staticmethod
    def kind(kind, attrs):
        # Calendrier de GLPI : champ « data-input » d'un flatpickr.
        if kind == 'date' or 'data-input' in attrs:
            return 'date'
        return kind


class SameServer(urllib.request.HTTPRedirectHandler):
    """GLPI redirige vers son adresse connue (http://localhost), pas vers le port publié de la CI."""

    def __init__(self, base):
        self.base = base

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        url = urllib.parse.urlsplit(newurl)
        newurl = self.base + url.path + ('?' + url.query if url.query else '')
        return super().redirect_request(req, fp, code, msg, headers, newurl)


class Session:
    def __init__(self, base, account):
        self.base = base
        login, _, password = account.partition(':')
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.jar), SameServer(base))
        text = self.get('/index.php')[1]
        token = re.search(r'name="_glpi_csrf_token" value="([^"]*)"', text)
        self.post('/front/login.php', {
            'login_name': login, 'login_password': password, 'noAUTO': '1',
            '_glpi_csrf_token': token.group(1) if token else '',
        })
        if 'login_password' in self.get('/front/central.php')[1]:
            sys.exit('::error::connexion impossible pour ' + login)

    def request(self, path, data=None):
        request = urllib.request.Request(self.base + path, data, {'Sec-Fetch-Site': 'same-origin'})
        try:
            with self.opener.open(request, timeout=90) as answer:
                kind = answer.headers.get('content-type', '')
                return answer.status, answer.read().decode('utf-8', 'replace') if 'html' in kind else '', answer.url
        except urllib.error.HTTPError as error:
            return error.code, error.read().decode('utf-8', 'replace'), error.url

    def get(self, path):
        return self.request(urllib.parse.quote(path, safe="/?&=%#+:,;@!$'()*[]~\\"))

    def post(self, path, fields):
        return self.request(path, urllib.parse.urlencode(fields).encode())


def local(base, page, href):
    """Chemin d'un lien de GLPI, None pour un autre site ou une ancre."""
    if href.startswith(('#', 'javascript:', 'mailto:', 'tel:')):
        return None
    url = urllib.parse.urlsplit(urllib.parse.urljoin(base + page, href))
    if url.hostname != urllib.parse.urlsplit(base).hostname or '.php' not in url.path or SKIP.search(href):
        return None
    return url.path + ('?' + url.query if url.query else '')


def shape(path):
    """Ce qui distingue deux liens : chaque fiche, et pour les autres pages les noms de leurs paramètres."""
    page, _, query = path.partition('?')
    record = re.search(r'(?:^|&)id=\d+', query)
    if page.endswith('.form.php') and record:
        return page + ' ' + record.group(0)
    return page + ' ' + ' '.join(sorted({part.partition('=')[0] for part in query.split('&')}))


def sessions(base, account):
    """Une session par navigateur simulé : PHP traite une seule requête à la fois par session."""
    return [Session(base, account) for _ in range(WORKERS)]


def each(pool, items, run):
    """run(session, élément) sur chaque élément, réparti entre les sessions."""
    def share(index):
        return [(item, run(pool[index], item)) for item in items[index::len(pool)]]
    with concurrent.futures.ThreadPoolExecutor(len(pool)) as executor:
        return [pair for part in executor.map(share, range(len(pool))) for pair in part]


def links(base, account):
    pool = sessions(base, account)
    pages = [PLUGIN + n for n in sorted(os.listdir(FRONT))
             if n.endswith('.php') and not n.endswith('.form.php') and not SKIP.search(n)]
    offered, seen, errors = {}, {}, []

    def read(session, path):
        status, text, _ = session.get(path)
        return status, [local(base, path, h) for h in Page(text).links] if status == 200 else []

    opened = 0
    for path, (status, found) in each(pool, pages, read):
        # Page saisie sans lien : le refus est la réponse voulue, pas l'erreur 500.
        if status >= 500:
            errors.append('%s : HTTP %d' % (path, status))
        opened += status == 200
        for link in found:
            if not link or shape(link) in offered:
                continue
            kind = (path, link.partition('?')[0])
            seen[kind] = seen.get(kind, 0) + 1
            if seen[kind] <= RECORDS:
                offered[shape(link)] = (link, path)
    targets = sorted(offered.values())
    for (link, origin), status in each(pool, targets, lambda s, target: s.get(target[0])[0]):
        if status >= 400:
            errors.append('lien proposé par %s vers une page en erreur %d : %s' % (origin, status, link))
    print('%d pages ouvertes, %d liens différents suivis' % (opened, len(targets)))
    if opened < 30 or len(targets) < 100:
        errors.append('trop peu de pages ou de liens : jeu de données absent ?')
    return errors


def wrong(name, kind, value):
    """Saisie malheureuse d'un champ."""
    if kind == 'select' or kind == 'hidden' or name.startswith('_'):
        return value
    if kind == 'date':
        return '20277-01-01'
    if kind in ('number', 'range'):
        return '99999999999999'
    return 'Texte bien trop long, collé depuis un document. ' * 8


def ordinary(name, kind, value):
    """Saisie courante d'un champ, la même à chaque envoi."""
    if kind in ('select', 'hidden') or name.startswith('_') or value not in ('', '0'):
        return value
    return {'date': '2027-01-15', 'number': '1', 'range': '1', 'email': 'essai@example.org'}.get(kind, 'Essai 1')


def forms(base, account):
    pool = sessions(base, account)
    names = [n for n in sorted(os.listdir(FRONT)) if n.endswith('.form.php')]

    def fill(session, name):
        passes = [send(session, name, entry) for entry in (wrong, ordinary, ordinary)]
        return None if passes[0] is None else ', '.join(why for why in passes if why)

    def send(session, name, entry):
        status, text, _ = session.get(PLUGIN + name)
        if status != 200:
            return None
        page = Page(text)
        token = re.search(r'glpi:csrf_token" content="([^"]*)"', text)
        # Fiche de GLPI : le formulaire est dans le premier onglet, chargé à part.
        if not any(f['add'] for f in page.forms) and page.tabs:
            page = Page(session.get(page.tabs[0])[1])
        form = next((f for f in page.forms if f['add']), None)
        if form is None:
            return None
        fields = {n: entry(n, k, v) for n, (k, v) in form['fields'].items()}
        fields['add'] = '1'
        fields['_glpi_csrf_token'] = token.group(1) if token else ''
        status, text, url = session.post(PLUGIN + name, fields)
        if status >= 500:
            return 'HTTP %d' % status
        title = re.search(r'<title>(.*?)</title>', text, re.S)
        said = (title.group(1) if title else '') + ' ' + ' '.join(re.findall(r'toast-body.*?</div>', text, re.S))
        found = NOT_OFFERED.search(said)
        return 'nom technique « %s » affiché (%s)' % (found.group(0), url) if found else ''

    results = [(name, why) for name, why in each(pool, names, fill) if why is not None]
    print('%d formulaires d\'ajout remplis' % len(results))
    errors = ['%s : %s' % (name, why) for name, why in results if why]
    if len(results) < 40:
        errors.append('trop peu de formulaires : compte sans droit ?')
    return errors


if __name__ == '__main__':
    if len(sys.argv) != 4 or sys.argv[2] not in ('links', 'forms'):
        sys.exit(__doc__)
    problems = (links if sys.argv[2] == 'links' else forms)(sys.argv[1].rstrip('/'), sys.argv[3])
    for problem in problems:
        print('::error::' + problem)
    sys.exit(1 if problems else 0)

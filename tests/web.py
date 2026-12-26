"""Fills a real form of the site as visitors do, then looks at what the messaging service was asked. web.py <address> <pictures> <1|2>"""
import json, os, re, subprocess, sys, time
from playwright.sync_api import sync_playwright

base, out, grav = sys.argv[1:4]
failed = []
CONFIG = 'user/config/plugins/whatsapp-form.yaml'


def ok(what, good):
    print('ok  ' if good else 'FAIL', what)
    good or failed.append(what)


def sent():
    return [json.loads(l) for l in open('sent.jsonl', encoding='utf-8')] if os.path.exists('sent.jsonl') else []


def log():
    return open('logs/grav.log', encoding='utf-8').read() if os.path.exists('logs/grav.log') else ''


def config(**more):
    c = dict(enabled='true', provider='meta', token='good-token', phone_number_id="'106540352242922'", template='website_message', language='en', to="'+20 100 123 4567'", country_code="'20'")
    c.update(more)
    open(CONFIG, 'w').write(''.join(f'{k}: {v}\n' for k, v in c.items()))
    subprocess.run(['bin/grav', 'clearcache', '-q'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def fresh():
    for f in ('sent.jsonl', 'logs/grav.log', 'user/data/whatsapp-form/sent.json'):
        os.path.exists(f) and os.remove(f)


with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_page(viewport={'width': 1100, 'height': 900}, device_scale_factor=1.5)
    page.set_default_timeout(10000)

    def submit(where, name='Nour Hassan', phone='0100 765 4321', message='Do you deliver on Friday?', keep=None):
        page.goto(base + where)
        page.fill('[name="data[name]"]', name)
        page.fill('[name="data[phone]"]', phone)
        page.fill('[name="data[message]"]', message)
        for box in ('days-fri', 'days-sat', 'extras-fast'):
            page.click(f'label[for="{box}"]')
        keep and page.screenshot(path=f'{out}/{keep}-{grav}.png')
        page.click('form button[type=submit]')
        page.wait_for_load_state('load')
        page.wait_for_timeout(300)
        return page.locator('body').inner_text()

    config()
    fresh()
    text = submit('/contact', message='First line\nsecond\tline {{ 7*7 }} {phone}', keep='form')
    asked = sent()
    ok('the visitor sees the thank-you text', 'Thank you, we got it' in text)
    ok('one message', len(asked) == 1)
    one = asked[0] if asked else {}
    print(json.dumps(one, ensure_ascii=False))
    ok('to Meta, from the number in the settings', one.get('path') == '/106540352242922/messages' and one['body']['messaging_product'] == 'whatsapp')
    ok('to the owner, digits only', one['body']['to'] == '201001234567')
    ok('the template and its language', one['body']['template']['name'] == 'website_message' and one['body']['template']['language'] == {'code': 'en'})
    words = [x['text'] for x in one['body']['template']['components'][0]['parameters']]
    ok('the words, on one line, never run as Twig and never filled twice', words[:2] == ['Nour Hassan', 'First line second line {{ 7*7 }} {phone}'])
    ok('ticked boxes by name, and a dash for a field that is not there', words[2:] == ['fri, sat', 'fast', '-'])
    ok('nothing in the log', 'whatsapp-form' not in log())

    fresh()
    for typed, wanted in (('0100 765 4321', '201007654321'), ('+44 7700 900123', '447700900123'), ('٠١٠٠٧٦٥٤٣٢٢', '201007654322'), ('0044 7700 900124', '447700900124')):
        submit('/confirm', phone=typed)
        got = sent()
        ok(f'to the visitor: {typed} is {wanted}', bool(got) and got[-1]['body']['to'] == wanted and got[-1]['body']['template']['language'] == {'code': 'ar'})
    count = len(sent())
    for typed in ('call me', '201007654321,201007654322', '12', '{message}'):
        text = submit('/confirm', phone=typed)
        ok(f'"{typed}" gets nothing and breaks nothing', len(sent()) == count and 'Thank you, we got it' in text)

    fresh()
    for i in range(5):
        text = submit('/confirm', phone='0100 765 4321')
    ok('three a day to one visitor, and the form still answers', len(sent()) == 3 and 'Thank you, we got it' in text)
    ok('the log says why, without the number', 'most_per_number' in log() and '201007654321' not in log())
    ok('the numbers are not kept', '7654321' not in open('user/data/whatsapp-form/sent.json').read())
    config(most_per_hour=2)
    fresh()
    for i in range(4):
        submit('/contact')
    ok('no more than two an hour when two is the limit', len(sent()) == 2 and 'most_per_hour' in log())

    for name, change, words in (('a wrong token', {'token': 'bad-token'}, 'Meta answered HTTP 401. Invalid OAuth access token …'),
                                ('a template that is not there', {'template': 'missing'}, 'HTTP 404. (#132001) Template name does not exist'),
                                ('no token', {'token': "''"}, 'no access token'), ('no phone number ID', {'phone_number_id': "''"}, 'no phone number ID'),
                                ('no template', {'template': "''"}, 'no template name')):
        config(**change)
        fresh()
        text = submit('/contact')
        ok(f'{name}: the form goes on and the log says it', 'Thank you, we got it' in text and words in log() and 'bad-token' not in log())
    config(template='moved')
    fresh()
    submit('/contact')
    ok('the token does not follow a redirect', [x['path'] for x in sent()] == ['/106540352242922/messages'])

    config(provider='arabybot', to="'+201001234567, +201001234568'")
    fresh()
    submit('/contact')
    asked = sent()
    print(json.dumps(asked[:1], ensure_ascii=False))
    ok('through ArabyBot, to two numbers', [x['body']['to'] for x in asked] == ['201001234567', '201001234568'] and all(x['path'] == '/messages/template' and x['token'] == 'Bearer good-token' for x in asked))
    ok('with its own way of writing it', asked[0]['body']['template'] == 'website_message' and asked[0]['body']['language'] == 'en' and asked[0]['body']['variables'][0] == 'Nour Hassan')
    config(provider='arabybot', template='missing')
    fresh()
    submit('/contact')
    ok('and the reason when it refuses', 'ArabyBot answered HTTP 404. There is no template with this name.' in log())

    # The settings page.
    config()
    page.goto(base + '/admin')
    page.wait_for_selector('input[type=password]', timeout=30000)
    page.wait_for_timeout(1500)
    page.locator('input[type=text], input[name*=username], input[autocomplete=username]').first.fill('owner')
    page.locator('input[type=password]').first.fill('Gr4v-Test-Only')
    page.keyboard.press('Enter')
    page.wait_for_timeout(6000)
    page.goto(base + '/admin/plugins/whatsapp-form')
    page.wait_for_timeout(6000)
    text = page.locator('body').inner_text()
    ok('the settings have their texts', 'Phone number ID' in text and 'PLUGIN_WHATSAPP_FORM' not in text)
    shown = page.evaluate("[...document.querySelectorAll('input')].filter(e => e.type !== 'password').map(e => e.value).join(' ')")
    ok('the token is not shown', 'good-token' not in shown and 'good-token' not in text)
    page.screenshot(path=f'{out}/settings-{grav}.png', full_page=True)
sys.exit(1 if failed else 0)

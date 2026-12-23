#!/bin/bash
# Runs inside a Grav site that has the plugin: bash user/plugins/whatsapp-form/tests/run.sh <folder for pictures> <1|2>
set -u
here=$(cd "$(dirname "$0")" && pwd)
export WHATSAPP_FORM_API=http://127.0.0.1:8098
bad=0
ok() { if eval "$2"; then echo "ok   $1"; else echo "FAIL $1"; bad=1; fi; }
python3 "$here/fake.py" & fake=$!
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8000 system/router.php > /tmp/web.log 2>&1 & web=$!
trap 'kill $fake $web 2> /dev/null' EXIT
mkdir -p user/config/plugins user/pages/90.contact user/pages/91.confirm

page() { # <file> <what the action says>
  cat > "$1" <<Y
---
title: Contact
form:
  name: $3
  fields:
    name: { label: Name, type: text, validate: { required: true } }
    phone: { label: 'WhatsApp number', type: tel }
    message: { label: Message, type: textarea }
    days: { label: 'Good days', type: checkboxes, options: { fri: Friday, sat: Saturday } }
    extras: { label: Extras, type: checkboxes, use: keys, options: { gift: Gift, fast: Fast } }
  buttons:
    submit: { type: submit, value: Send }
  process:
    - whatsapp:
$2
    - message: 'Thank you, we got it.'
---
# Contact us
Y
}
page user/pages/90.contact/form.md "        variables: ['{name}', '{message}', '{days}', '{extras}', '{not_a_field}']" contact
page user/pages/91.confirm/form.md "        to: '{phone}'
        template: message_received
        language: ar
        variables: ['{name}']" confirm

config() { printf '%s\n' "enabled: true" "$@" > user/config/plugins/whatsapp-form.yaml; bin/grav clearcache -q > /dev/null 2>&1; }
config 'token: good-token' "phone_number_id: '106540352242922'" 'template: website_message' "country_code: '20'"
sleep 1
rm -f sent.jsonl
bin/plugin whatsapp-form send +201001234567 --var=Nour --var='Do you deliver?' > out.txt 2>&1; code=$?
cat out.txt sent.jsonl
ok 'the test command sends' "[ $code = 0 ] && grep -q '\"to\": \"201001234567\"' sent.jsonl && grep -q 'Do you deliver?' sent.jsonl"
bin/plugin whatsapp-form send 12 > out.txt 2>&1; code=$?
ok 'and refuses what is not a number' "[ $code = 2 ] && grep -q 'country code' out.txt"
bin/plugin whatsapp-form send +201001234567 --template=missing > out.txt 2>&1; code=$?
ok 'and says why a message was refused' "[ $code = 1 ] && grep -q 'Template name does not exist' out.txt"
WHATSAPP_FORM_TOKEN=other bin/plugin whatsapp-form send +201001234567 > out.txt 2>&1
ok 'the environment variable comes first' "tail -1 sent.jsonl | grep -q 'Bearer other'"

python3 "$here/web.py" http://127.0.0.1:8000 "$1" "$2" || { bad=1; tail -20 /tmp/web.log; tail -20 logs/grav.log; }
exit $bad

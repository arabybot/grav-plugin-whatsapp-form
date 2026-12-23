# WhatsApp Form Messages for Grav

A `whatsapp` action for the [Form plugin](https://github.com/getgrav/grav-plugin-form). When a visitor submits a form, a WhatsApp template message goes to you, to the visitor, or to both.

It sends in one of two ways, and you choose in the settings:

- **Meta's Cloud API**, with your own WhatsApp Business account and token. Nothing stands between your site and Meta.
- **[ArabyBot](https://arabybot.com)**, with a send key, when your number is already connected there and your team answers from its inbox.

Works with Grav 1.7 and Grav 2. PHP 7.3 or later.

![A contact form of a Grav site, and the settings of the plugin in the Admin](https://raw.githubusercontent.com/arabybot/grav-plugin-whatsapp-form/main/.github/settings.png)

## Install

```bash
bin/gpm install whatsapp-form
```

Or copy this repository to `user/plugins/whatsapp-form`.

## Set up

1. **Make a template.** WhatsApp only lets a business open a conversation with an approved template. In the [WhatsApp Manager](https://business.facebook.com/wa/manage/message-templates/), add one of the Utility category named `website_message`:

   ```text
   New message on the website from {{1}}.

   {{2}}

   You can answer them now.
   ```

2. **Fill in the settings**, in Admin > Plugins > WhatsApp Form Messages, or in `user/config/plugins/whatsapp-form.yaml`:

   ```yaml
   enabled: true
   provider: meta                      # or arabybot
   token: ''                           # or the environment variable WHATSAPP_FORM_TOKEN
   phone_number_id: '106540352242922'  # Meta only
   template: website_message
   language: en
   to: '+201001234567'                 # you
   country_code: '20'                  # for numbers typed without one
   ```

3. **Try it.** This sends one real message:

   ```bash
   bin/plugin whatsapp-form send +201001234567 --var="Nour" --var="Do you deliver on Friday?"
   ```

## In a form

Add the action to `process`. This one sends every message to you:

```yaml
form:
  name: contact
  fields:
    name: { label: Name, type: text, validate: { required: true } }
    message: { label: Message, type: textarea }
  buttons:
    submit: { type: submit, value: Send }
  process:
    - whatsapp:
        variables: ['{name}', '{message}']
    - message: 'Thank you, we got it.'
```

`variables` fill `{{1}}`, `{{2}}` and so on, in order. `{name}` is what the visitor typed in the field called `name`; text around it is kept, as in `'Order from {name}'`.

To confirm to the visitor, send to the number they typed:

```yaml
    - whatsapp:
        to: '{phone}'
        template: message_received
        language: en
        variables: ['{name}']
```

| Setting | What it is |
| --- | --- |
| `to` | One or more numbers, or a `{field}`. Without it, the number in the settings |
| `template` | The template's name. Without it, the one in the settings |
| `language` | The template's language code |
| `variables` | The template's variables, in order |

Ask visitors for permission before you message them, next to the phone field.

## What it does with a form that anyone can fill

- **A limit for each hour** (60) and **for each number a visitor types** (3 a day), so a robot cannot spend your balance or use your site to bother someone. Both are settings. A captcha in the form is still a good idea.
- **Visitors' words are only words.** `{name}` is replaced once, never run as Twig, put on one line and cut at 500 characters.
- **One number for each visitor.** Several numbers typed in one field are refused.
- **The form never breaks.** When a message cannot be sent, the visitor sees your thank-you text and `logs/grav.log` says what WhatsApp answered.
- **Numbers are not kept.** The log shows only their first and last digits, and the counter keeps fingerprints for one day.

Arabic and Persian digits are read too: `٠١٠٠١٢٣٤٥٦٧` is a phone number.

## When a message does not arrive

Look in `logs/grav.log` for `whatsapp-form`. The usual answers:

| Answer | Meaning |
| --- | --- |
| `#132001 Template name does not exist in the translation` | The name or the language code is not the one in the WhatsApp Manager |
| `#132000 Number of parameters does not match` | The template has more or fewer variables than the form gives |
| `#131030 Recipient phone number not in allowed list` | Meta's test number sends only to numbers you added there |
| `HTTP 401` | The token has ended. Use a system user's permanent token |

## Tests

Each change is tested on Grav 1.7 and Grav 2 with PHP 7.4 to 8.5: a browser fills real forms, and a stand-in for the messaging service checks what was sent. See [tests](https://github.com/arabybot/grav-plugin-whatsapp-form/tree/main/tests).

## License

MIT. Made by [ArabyBot](https://arabybot.com), a business messaging platform from Cairo. WhatsApp is a trademark of Meta; this plugin is not made by Meta.

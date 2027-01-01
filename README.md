# Plug ChatBot
Site: https://nafcorp.com.au/plugchatbot/

WordPress download: https://wordpress.org/plugins/plug-chatbot/

A free AI chatbot for WordPress with OpenAI and Grok. Everything runs and is stored in your own WordPress site.

## Description

Plug ChatBot helps businesses answer common customer questions, guide visitors to the right service, and collect follow-up details when the team is not available.

Connect OpenAI, Grok, or both, and choose which one writes the replies. You can also use the optional PluginChatBot AI to start without an OpenAI key.

Visitor questions, and the business information you choose to share, are sent to the AI service you pick. See `readme.txt` (External services) for what is sent and the terms and privacy links of each service.

## Features

- OpenAI and xAI Grok chat
- Dashboard and Analytics: conversations, visitors, leads, funnel, top and unanswered questions, team performance, visitor ratings
- Conversations inbox with live chat, notes, tags and saved replies
- Leads list with lead score, filters and CSV export
- Tickets: "Leave a message" and "Request a call" when your team is offline, with email replies
- Appointments: visitors book a free time in the chat; you accept, move or cancel bookings on the Appointments page
- AI Builder with templates, a Playground to test answers, and an Improve answers page
- Learns from your own pages and posts, from other websites or sitemaps you add, and from business files
- WooCommerce product answers
- Optional visitor memory (with consent), visitor details capture and email copies of chats
- Ratings, suggested next questions, light or dark chat window, 14 visitor languages, answers shown while they are written, optional voice replies
- Personal data export and erase, and a full clean-up when the plugin is deleted

## Installation

1. In WordPress go to **Plugins → Add New**, search for "Plug ChatBot" (or upload the ZIP file), and install it.
2. Activate the plugin.
3. Open **Plug ChatBot → AI Builder** and add your OpenAI or Grok key, or choose PluginChatBot AI.
4. Visit your website to see the chat.

## Cookie banner integration

After the widget has initialized, call `window.PlugChatBot.forgetMe()` to use
the same visitor-memory deletion as the chat's **Forget me** button. It works
in every consent mode, including when memory is disabled. The request uses
the widget's existing nonce and visitor cookie. It returns a jQuery promise;
use `.done()` for a successful server response and `.fail()` to offer a retry.
Earlier memory consent requests finish before deletion is sent.

```js
window.PlugChatBot.forgetMe()
    .done(function(response) {
        // The server accepted the request; response.data contains memory status.
    })
    .fail(function() {
        // Let the visitor retry.
    });
```

This clears visitor memory and records a declined choice. It does not delete
conversation history or every item of personal data held by WordPress.
The existing `setMemoryConsent(true | false)` and pre-load `memoryConsent`
setting remain available for the **Your website decides** consent mode.

## Visitor chat history

When chat history is enabled, visitors can move a chat to Trash, restore it
within 30 days, or permanently remove it from their widget history. The chat
list remains in that browser; Trash status is saved on the website. These
actions do not delete the business's conversation record in WordPress.

When WhatsApp is connected and enabled as a continuation option, visitors can
consent to share a short summary and temporary reference in a prefilled
WhatsApp message. The handoff is completed only when they send that message.
Their WhatsApp replies and team responses continue in the original conversation.

## Changelog

See `readme.txt` for the full changelog.

## Contact Us
support@nafcorp.com.au

## Technical
Requires at least: 6.2
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 2.2.0

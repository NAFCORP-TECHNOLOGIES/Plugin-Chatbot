=== Plug ChatBot ===
Contributors: nafcorptech
Tags: chatbot, ai, openai, grok, xai
Requires at least: 6.2
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 2.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A WordPress AI assistant with OpenAI and Grok, business knowledge, visitor follow-up, conversation records, email copies, and voice replies.

== Description ==

Plug ChatBot helps WordPress businesses answer common customer questions, guide visitors to the right service, and collect useful follow-up details when the team is unavailable.

The administrator can connect OpenAI, Grok, or both, then choose which service prepares live customer replies. Business files are managed separately for each provider so information is sent only to the selected document library.

Current capabilities include:

* Dashboard with conversations, visitors, leads, conversion funnel and top questions
* Conversations inbox (unread counts) and Leads list (status, CSV), stored in your WordPress database
* Visitors can trash, restore or remove chats from their history; your copy stays
* Continue on WhatsApp, only with the visitor's consent
* Provider-specific business knowledge files
* Custom AI identity, welcome message, conversation shortcuts, and business guidelines
* Optional visitor name and email capture with an optional phone number
* Conversation history stored in WordPress (can be turned off), with team email copies
* Optional OpenAI voice replies with an AI-generated voice disclosure
* OpenAI-only extra content safety when OpenAI is the active provider
* Brand colour, widget position, reply length, and usage protection controls
* AI Builder with templates, a Playground to test answers, and an Improve answers page
* Analytics page with trends, funnel, questions, team performance and visitor ratings
* Appointments: visitors verify their email, pick a staff member and time; you accept, move or cancel
* Show the same chatbot on your Webflow or Wix site (allowed addresses only)
* Tickets: "Leave a message" and "Request a call" when offline, with email replies; optionally also in HubSpot
* Learn from your own pages and posts, and from other websites or sitemaps you add
* Visitor ratings, suggested next questions, light or dark chat window, 14 visitor languages and answers shown while they are written
* Optional PluginChatBot AI, to use the chatbot without an OpenAI key
* WooCommerce order status with an email code check, and back in stock emails
* Integrations page: send leads to your own HubSpot or GoHighLevel account as contacts, with chat, appointment and ticket notes
* WhatsApp, Messenger and Instagram: the chatbot answers messages to your business on these apps (with your own Meta app), and your team can reply from Conversations

== External services ==

This plugin connects to external AI services only when the corresponding integration or feature is configured and used.

= PluginChatBot AI (optional) =

Only when the administrator clicks "Use PluginChatBot AI" in Plug ChatBot > Settings, and only while no own OpenAI key is saved, the plugin sends its OpenAI requests to PluginChatBot (https://app.pluginchatbot.com), run by NAFCORP, instead of to OpenAI directly. PluginChatBot checks each request and sends it to OpenAI with PluginChatBot's own OpenAI account, so the site owner does not need an OpenAI account. Free use has a daily and monthly message limit.

PluginChatBot receives:

* When you turn it on: your site address and the plugin version
* The same requests listed under OpenAI below (visitor messages, instructions, knowledge files, voice text and safety checks), to pass them to OpenAI
* A site token that identifies your site; PluginChatBot keeps only a hash of it and counts how many messages your site used
* While it is on: a usage check (/api/wp-platform/status) when Plug ChatBot > Settings opens, at most once every 5 minutes, to show the messages used
* When you stop using it: one disconnect request (/api/wp-platform/disconnect)

PluginChatBot does not keep chat messages or files itself; they go on to OpenAI as described below. Chats, leads and settings stay in WordPress. "Stop using PluginChatBot AI" removes the site's knowledge libraries on PluginChatBot's OpenAI account.

* Privacy policy: https://pluginchatbot.com/legal/privacy-policy
* Terms of service: https://pluginchatbot.com/legal/terms-of-service

= OpenAI =

Requests go to OpenAI's API at https://api.openai.com. OpenAI may receive:

* Visitor chat messages and configured business instructions when OpenAI is the active provider
* Optional visitor contact details included in conversation context
* Business files uploaded in AI Builder > Knowledge with OpenAI selected
* Your knowledge: published pages and posts (when "Learn from this site" is on), pages from "Other websites" and Improve answers
* Optional content-safety and voice requests
* When lead scoring or visitor memory (with the visitor's consent) is on: the newest chat messages, to note budget, timeline, need, name and preferred contact (sent with `store` off)
* AI summaries: when your team clicks "Write a summary", and for each new ticket while "Write an AI summary for each new ticket" is on (the default, up to 30 a day): that chat's messages and contact details (xAI instead when Grok is active)
* When the Store step is on: product names and prices from your WooCommerce store that match the visitor's question (links, images and stock data stay on your site)
* When order help is on: only that a code was emailed or an order card is shown (never the code, address, phone or payment details)
* Notes you type in "Write a Knowledge Page", to draft the page (sent with `store` off)
* When appointments are on: your services, booking time zone, configured staff names and free times calculated from your booking hours, and the name, email, phone and note the visitor gives to book

Chat requests are sent with OpenAI's `store` option turned on, so OpenAI keeps the conversation on its side to continue it on the next message (OpenAI's own data-retention rules apply).

Service information:

* API documentation: https://platform.openai.com/docs/api-reference
* API pricing: https://openai.com/api/pricing/
* Privacy policy: https://openai.com/policies/row-privacy-policy/
* Terms of use: https://openai.com/policies/terms-of-use/

= xAI =

Requests go to xAI's API at https://api.x.ai (chat) and https://management-api.x.ai (business files). xAI may receive:

* Visitor chat messages and configured business instructions when Grok is the active provider
* Optional visitor contact details included in conversation context
* Business files uploaded in AI Builder > Knowledge with Grok selected
* Your knowledge: published pages and posts (when "Learn from this site" is on), pages from "Other websites" and Improve answers
* Document-management requests when a xAI Management API Key is configured

Service information:

* API documentation: https://docs.x.ai/
* Console and API keys: https://console.x.ai/
* Privacy policy: https://x.ai/legal/privacy-policy
* Terms of service: https://x.ai/legal/terms-of-service

= Websites you add under "Other websites" =

Only when you add a website or sitemap in the AI Builder Knowledge step, when you click Refresh, or on the refresh schedule you chose, your server requests that site's robots.txt, sitemap and pages. No data about your visitors is sent in these requests. Remove the website to stop them.

= HubSpot (optional) =

Only when you connect HubSpot on the Plug ChatBot > Integrations page with your own HubSpot key, your site sends data straight to HubSpot's API (https://api.hubapi.com). Nothing goes through PluginChatBot or NAFCORP.

HubSpot receives:

* When you connect: a check that the key can read contacts, and a request for your HubSpot account ID
* About a minute after a lead is saved or changed (and again when its chat ends): the lead's name, email address, phone number, country and city, to create or update a HubSpot contact
* When "Add the chat as a note" is on (the default): a note on that contact with the page the chat started on, the start time, the lead score, what the visitor asked about, the budget, timeline and need, and the chat messages
* When "Add an AI summary to the note" is on (off by default): a short summary of the ended chat, written by your own AI service (see OpenAI or xAI above)
* When "Add appointments and tickets as notes" is on (the default): a note with the details when a booking or ticket is made or changed, including the assigned staff member when one is selected
* When AI Builder > Actions > "Send confirmed tickets to" is set to "PluginChatBot and HubSpot" and a visitor confirms an AI-suggested support ticket: the ticket subject and details, visitor name, email and phone, priority, and a WordPress reference are sent to create a HubSpot ticket. The WordPress copy remains if the HubSpot request fails. This needs HubSpot ticket read and write permissions and controls ticket records only; the separate ticket-as-note option still applies.
* When you click "Send all leads now": the same data for your newest 1,000 leads
* When "Customer look-up in HubSpot" is on and a visitor typed the code emailed to them: their email address, to show them their own contact's name, stage and dates

Disconnect HubSpot on the same page to stop this; the key is then deleted. Contacts and notes already in HubSpot stay there and must be deleted in HubSpot.

* Service: https://www.hubspot.com/
* API documentation: https://developers.hubspot.com/docs/api-reference/overview
* Terms of service: https://legal.hubspot.com/terms-of-service
* Privacy policy: https://legal.hubspot.com/privacy-policy

= WhatsApp, Messenger and Instagram by Meta (optional) =

Only when you connect WhatsApp, or Messenger & Instagram, on the Plug ChatBot > Integrations page with your own Meta app details, your site talks to Meta's Graph API (https://graph.facebook.com). Nothing goes through PluginChatBot or NAFCORP.

* When you connect: your site checks the details with Meta and subscribes your app to that number's or Page's messages.
* When someone messages your WhatsApp number, Page or Instagram account: Meta sends the message, the sender's ID (for WhatsApp, their phone number and profile name) to your site's webhook (/wp-json/plug-chatbot/v1/meta). Every request must be signed with your App secret, or it is refused.
* When the chatbot or your team replies: the reply text and the customer's ID are sent to Meta. After 24 hours without a customer message, your team can send an approved WhatsApp template: the template list is loaded from Meta (kept 1 hour), then the template and its values are sent.
* When a website visitor consents to Continue on WhatsApp and sends the prefilled message: a short summary and a temporary reference are sent to Meta in that message. The reference is stored briefly to handle webhook retries and removed by daily cleanup, generally within 48 hours.
* After a reply: Meta sends delivery and read updates to the same webhook; only the status is saved.
* "Send a test message": the number you type and the chosen template or text.

Disconnect on the same page to stop this; the keys are then deleted. Messages already in WhatsApp, Messenger or Instagram stay there.

* Service: https://developers.facebook.com/docs/whatsapp/cloud-api/ and https://developers.facebook.com/docs/messenger-platform/
* Meta terms: https://www.facebook.com/legal/terms and https://developers.facebook.com/terms/
* WhatsApp Business terms: https://www.whatsapp.com/legal/business-terms
* Privacy policies: https://www.facebook.com/privacy/policy and https://www.whatsapp.com/legal/privacy-policy

= GoHighLevel (optional) =

Only when you connect GoHighLevel on the Plug ChatBot > Integrations page with your own Private Integration token and Location ID, your site sends data straight to GoHighLevel's API (https://services.leadconnectorhq.com). Nothing goes through PluginChatBot or NAFCORP.

* When you connect: a check that the token can read contacts, and a request for the location name
* About a minute after a lead is saved or changed, when you click "Send all leads now" or "Try again": the lead's name, email, phone, country and city, to create or update a contact, and a note with the chat (when "Add the chat as a note" is on)
* When "Add appointments and tickets as notes" is on: the same booking and ticket notes as for HubSpot, including the assigned staff member when one is selected

Disconnect on the same page to stop this; the token is then deleted. Contacts and notes already in GoHighLevel stay there.

* Service: https://www.gohighlevel.com/
* API documentation: https://marketplace.gohighlevel.com/docs/
* Terms of service: https://www.gohighlevel.com/terms-of-service
* Privacy policy: https://www.gohighlevel.com/privacy-policy

= Email =

When a visitor ends a chat, the transcript is emailed with your site's own email system (`wp_mail`) to the team addresses you set on the Email & logs page. If the visitor gave an email address, they get a copy too. Resetting a chat never sends email. Visitor copies are limited to 3 per visitor IP and 50 per site each day.

Appointment notification emails are off until you turn them on in AI Builder, Appointments. Before a chat booking is saved, the visitor must verify their email with a one-time code; if they have already verified that address in the same chat, no new code is sent. This verification email is separate from appointment notification settings. "Email the visitor" sends the visitor an email when a booking is received, accepted, declined, changed or cancelled, and a reminder before the time you choose. These emails include a calendar file (.ics), an "Add to Google Calendar" link (it only opens Google Calendar in the visitor's browser; your site sends nothing to Google) and a private link to change or cancel. "Email the team" tells your team addresses when a visitor books, changes or cancels. All are sent with `wp_mail`, at most 20 a day to one visitor address and 300 a day per site. Reminders are sent hourly, once per booking.

Team notifications are off until you turn them on in Email & logs, Email Copies. They email your team addresses when a new lead is captured, a visitor asks to talk to a person or a chat is rated Bad, email a team member when someone else assigns a chat to them, and send a weekly summary every Monday morning. All are sent with `wp_mail`, at most one of each kind per chat an hour and 200 a day per site. Desktop alerts for waiting chats are browser notifications each team member turns on in Conversations; nothing is sent to an outside service.

= Data stored in WordPress =

Chats, leads, tickets and bookings are stored in this site's own database. The full list is in the FAQ: "What does the plugin store in WordPress?"

== Features ==

* Select OpenAI or Grok as the active customer chat service
* Configure separate authenticated-encrypted API keys and refresh available provider models from the connected account
* Preview the widget before saving
* Embed the live chatbot on an allowed HTTPS Webflow or Wix site from AI Builder > Install; the widget and conversations remain hosted by WordPress
* Route chats that need a person, and tickets, to departments and to the team member with the fewest open chats, with out of office and a department filter (off until you turn it on)
* Give team members the Chat agent role so they can answer chats, tickets and appointments without managing the site or the chatbot's settings

== Installation ==

= Automated Installation =

1. Log in to your WordPress admin dashboard.
2. Navigate to **Plugins → Add New → Upload Plugin**.
3. Upload the `plug-chatbot.zip` file and click **Install Now**.
4. Click **Activate Plugin**.
5. Open **Plug ChatBot** from the WordPress admin menu.
6. Complete the initial setup by connecting your AI provider (OpenAI, Grok, or both).
7. Choose your preferred AI model and configure your chatbot settings.
8. Test the chatbot on your website to ensure everything is working correctly.

= Manual Installation =

1. Download the `plug-chatbot.zip` plugin package.
2. Extract the ZIP file on your computer.
3. Upload the `plug-chatbot` folder to `/wp-content/plugins/` using FTP or your hosting file manager.
4. Log in to your WordPress admin dashboard.
5. Navigate to **Plugins** and activate **Plug ChatBot**.
6. Open **Plug ChatBot** from the WordPress admin menu.
7. Connect your AI provider (OpenAI, Grok, or both).
8. Select your preferred AI model.
9. Set up your chatbot in Plug ChatBot > AI Builder (basics, look, knowledge and behaviour).
10. Visit your website and verify that the chatbot is working as expected.

== Screenshots ==

1. Plug ChatBot AI settings for your website.
2. Plug ChatBot conversation history and email copies.
3. Plug ChatBot leads captured from chats.
4. Plug ChatBot dashboard.

== Frequently Asked Questions ==

= What does the plugin store in WordPress? =

Chat and lead records are stored in this site's own database. When "Save conversations and leads" is on (default for new installs), the plugin stores chat messages, the start page, browser language, the country your host or CDN already sends (such as Cloudflare's CF-IPCountry; no lookup service), and any name, email, phone, rating or feedback the visitor gives. It also stores, only when the feature is on: bookings (name, email, phone, note, service, time), back in stock requests (email and product, up to 180 days), chat summaries and visitor memory (with consent), agent action history (90 days), HubSpot and GoHighLevel keys (encrypted), lead contact and note IDs, and HubSpot ticket IDs and sync status with their WordPress ticket messages; Meta tokens (encrypted) with WhatsApp, Messenger and Instagram chats and leads; and team-added lead country and city. Appointment verification challenges are stored only briefly as hashes while a chat booking awaits email verification. Meta message IDs and delivery status are kept 7 days. Nothing is sent to PluginChatBot or NAFCORP, except when PluginChatBot AI is turned on (see External services). Older versions may have saved the visitor's IP address in transcripts. Daily counts without personal details are kept up to two years. Chat state uses a short-lived HTTP-only cookie, transients and browser session storage; no PHP sessions. When Webflow embedding is enabled, the visitor's browser also keeps a signed anonymous session token in local storage so the WordPress-hosted chatbot works without third-party cookies; temporary chat state is kept in WordPress transients for up to 24 hours. Conversations are deleted after the days set on the Email & logs page (180 by default); leads stay until you delete them. Deleted conversations, tickets and leads stay in Recently deleted for 30 days. The WordPress personal data tools (Tools > Export / Erase Personal Data) cover all of this by email; the eraser reminds you to delete the person and any HubSpot ticket in HubSpot, or the person in GoHighLevel. A WhatsApp lead with only a phone number is deleted from the Leads page.

= Do I need both OpenAI and xAI API keys? =

No. Connect the service you want to use for customer chat. Both can be saved so you can switch later.

= Why is a second Grok key used for business files? =

Grok uses a separate document-management credential to organise files used in customer answers. The interface calls this the xAI Management API Key.

= Does Grok use OpenAI business files? =

No. Each provider maintains its own business file library. Choose the provider in Plug ChatBot > AI Builder > Knowledge before uploading or managing files.

= Are voice replies available with Grok? =

No. Voice replies and extra content safety are shown and executed only when OpenAI is the active customer chat service. Saved preferences are retained when switching providers.

= Is a visitor phone number required? =

No. A visitor name and valid email address are sufficient when visitor follow-up is enabled. The phone number is optional.

= Can visitors restore or permanently remove a chat from their chat list? =

Yes. Visitors can move a chat to Trash and restore it for 30 days, or permanently remove it from their widget chat history. This does not delete the business's conversation record in WordPress.

= Can I use my WordPress chatbot on a Webflow or Wix site? =

Yes. In AI Builder > Install, enable Webflow embedding, enter each HTTPS site origin, save, then add the generated embed code to the Webflow site's footer custom code and publish. Only the exact origins you allow can load the widget. The chatbot and its conversations continue to run on your WordPress site.

For Wix, turn on the Wix website card in the same place, add your connected domain, save, then paste the code in Wix Settings > Custom code (All pages, Body - end) and publish. Wix needs a Premium plan with a connected domain for custom code.

= How does Continue on WhatsApp work? =

When WhatsApp is connected and enabled in AI Builder, a visitor can agree to prepare a WhatsApp message containing a short summary and temporary reference. Nothing is sent until the visitor sends the message in WhatsApp. The reference links their replies and the team's WhatsApp responses to the original website conversation.

= Does this plugin send data to external services? =

Yes, only for the services you set up: your AI service (OpenAI or xAI, or PluginChatBot AI if you turn it on instead of an OpenAI key) gets visitor messages, instructions and your knowledge; websites you add under Other websites are read by your server; HubSpot and GoHighLevel get leads only if you connect them on the Integrations page; Meta gets WhatsApp, Messenger and Instagram messages only if you connect them there. Each service is listed under External services with what it receives and its terms and privacy policy.

= Can team members answer chats without full access? =

Yes. The plugin adds a Chat agent role. Add a user under Users > Add New with that role (or see Email & logs, Email Copies, Team members). Chat agents see only Conversations, Tickets and Appointments, where they can reply, add notes and tags, assign and close chats, and handle tickets and bookings. Deleting, CSV downloads, saved reply and tag management, Settings, the AI Builder, Analytics, Leads and the rest of the site stay with administrators. Uninstalling the plugin removes the role; those users keep their account with no role until you give them another one.

= How does ticket routing work? =

Turn it on in Settings, Ticket routing. Add departments with the words visitors use (for example Sales: price, quote) and the people who answer them. When a visitor asks for a person or leaves a ticket, the chat goes to the department whose words appear most in the visitor's messages (or your default department) and to the available person there with the fewest open chats, up to the limit you set. A private note in the chat says who it went to. Team members can set themselves out of office with a back-on date on the Conversations page; their open chats move to the rest of the team. Chats nobody can take yet are checked again every 5 minutes by a WordPress cron job that runs only while routing is on. No AI is used for this and nothing is sent to another service.

= Can I store conversations in WordPress? =

Yes. New installs save conversations and leads in WordPress so the Dashboard, Conversations and Leads pages work. You can turn this off on the Email & logs page.

== Changelog ==

= 2.2.0 =

* New admin menu: Dashboard, Conversations, Leads, Tickets, Appointments, Analytics, Templates, AI Builder, Playground, Improve answers, Integrations, Settings and Email & logs.
* AI Builder in 8 steps with templates, live preview, knowledge from files, your own pages and other websites, Store (WooCommerce products, order help, back in stock) and actions.
* Conversations inbox for your team: take over from the AI, assign, notes, tags, saved replies, ticket routing and a Chat agent role.
* Leads with score and status, Tickets ("Leave a message", "Request a call") and Appointments booked in the chat, with optional emails.
* Visitor ratings, suggested next questions, 14 visitor languages, light or dark chat window and answers shown while they are written.
* Integrations: HubSpot, GoHighLevel, and WhatsApp, Messenger and Instagram with your own Meta app.
* Optional PluginChatBot AI to use the chatbot without an OpenAI key.
* Recently deleted (30 days), privacy export and erase, and uninstall clean-up for all new data.
* Many fixes from testing; see changelog.txt for the full list.

= Older versions =

See changelog.txt in the plugin folder.

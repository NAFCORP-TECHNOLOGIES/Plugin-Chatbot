=== Plug ChatBot ===
Contributors: nafcorptech
Tags: chatbot, ai, openai, grok, xai
Requires at least: 6.2
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A WordPress AI assistant with OpenAI and Grok, business knowledge, visitor follow-up, conversation records, email copies, and voice replies.

== Description ==

Plug ChatBot helps WordPress businesses answer common customer questions, guide visitors to the right service, and collect useful follow-up details when the team is unavailable.

The administrator can connect OpenAI, Grok, or both, then choose which service prepares live customer replies. Business files are managed separately for each provider so information is sent only to the selected document library.

Current capabilities include:

* Dashboard with conversations, visitors, leads, conversion funnel and top questions
* Conversations inbox and Leads list (with status and CSV download), all stored in your own WordPress database
* Provider-specific business knowledge files
* Custom AI identity, welcome message, conversation shortcuts, and business guidelines
* Optional visitor name and email capture with an optional phone number
* Conversation history stored in WordPress (can be turned off)
* Team email copies of completed conversations
* Optional OpenAI voice replies with an AI-generated voice disclosure
* OpenAI-only extra content safety when OpenAI is the active provider
* Brand colour, widget position, reply length, and usage protection controls
* AI Builder with templates, a Playground to test answers, and an Improve answers page
* Analytics page with trends, funnel, questions, team performance and visitor ratings
* Appointments: visitors book a free day and time in the chat, and you accept, move or cancel bookings on the Appointments page
* Tickets: "Leave a message" and "Request a call" when your team is offline, with email replies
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

PluginChatBot does not keep chat messages or files itself; they go on to OpenAI as described below. Chats, leads and settings stay in WordPress. "Stop using PluginChatBot AI" removes the site's knowledge libraries on PluginChatBot's OpenAI account.

* Privacy policy: https://pluginchatbot.com/legal/privacy-policy
* Terms of service: https://pluginchatbot.com/legal/terms-of-service

= OpenAI =

OpenAI may receive:

* Visitor chat messages and configured business instructions when OpenAI is the active provider
* Optional visitor contact details included in conversation context
* Business files uploaded under the OpenAI Business Knowledge view
* Your knowledge: published pages and posts (when "Learn from this site" is on), pages from "Other websites" and Improve answers
* Optional content-safety and voice requests
* When lead scoring or visitor memory (with the visitor's consent) is on: the newest chat messages, to note budget, timeline, need, name and preferred contact (sent with `store` off)
* When the Store step is on: product names and prices from your WooCommerce store that match the visitor's question (links, images and stock data stay on your site)
* When order help is on: only that a code was emailed or an order card is shown (never the code, address, phone or payment details)
* Notes you type in "Write a Knowledge Page", to draft the page (sent with `store` off)
* When appointments are on: your services and opening hours, the free times found for the visitor, and the name, email, phone and note the visitor gives to book

Chat requests are sent with OpenAI's `store` option turned on, so OpenAI keeps the conversation on its side to continue it on the next message (OpenAI's own data-retention rules apply).

Service information:

* API documentation: https://platform.openai.com/docs/api-reference
* API pricing: https://openai.com/api/pricing/
* Privacy policy: https://openai.com/policies/row-privacy-policy/
* Terms of use: https://openai.com/policies/terms-of-use/

= xAI =

xAI may receive:

* Visitor chat messages and configured business instructions when Grok is the active provider
* Optional visitor contact details included in conversation context
* Business files uploaded under the Grok Business Knowledge view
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
* When "Add appointments and tickets as notes" is on (the default): a note with the details when a booking or ticket is made or changed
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
* When "Add appointments and tickets as notes" is on: the same booking and ticket notes as for HubSpot

Disconnect on the same page to stop this; the token is then deleted. Contacts and notes already in GoHighLevel stay there.

* Service: https://www.gohighlevel.com/
* API documentation: https://marketplace.gohighlevel.com/docs/
* Terms of service: https://www.gohighlevel.com/terms-of-service
* Privacy policy: https://www.gohighlevel.com/privacy-policy

= Email =

When a visitor ends a chat, the transcript is emailed with your site's own email system (`wp_mail`) to the team addresses you set on the Email & logs page. If the visitor gave an email address, they get a copy too. Resetting a chat never sends email. Visitor copies are limited to 3 per visitor IP and 50 per site each day.

Appointment emails are off until you turn them on in AI Builder, Appointments. "Email the visitor" sends the visitor an email when a booking is received, accepted, declined, changed or cancelled, and a reminder before the time you choose. These emails include a calendar file (.ics), an "Add to Google Calendar" link (it only opens Google Calendar in the visitor's browser; your site sends nothing to Google) and a private link to change or cancel. "Email the team" tells your team addresses when a visitor books, changes or cancels. All are sent with `wp_mail`, at most 20 a day to one visitor address and 300 a day per site. Reminders are sent hourly, once per booking.

Team notifications are off until you turn them on in Email & logs, Email Copies. They email your team addresses when a new lead is captured, a visitor asks to talk to a person or a chat is rated Bad, email a team member when someone else assigns a chat to them, and send a weekly summary every Monday morning. All are sent with `wp_mail`, at most one of each kind per chat an hour and 200 a day per site. Desktop alerts for waiting chats are browser notifications each team member turns on in Conversations; nothing is sent to an outside service.

= Data stored in WordPress =

When "Save conversations and leads" is on (the default for new installs), the plugin stores each chat message, the page the chat started on, the visitor's browser language, the visitor's country when your host or CDN already provides it (such as Cloudflare's CF-IPCountry header; no lookup service is used), any name, email address and phone number the visitor shares, and any chat rating or answer feedback the visitor gives, in this site's own database. Agent action history is kept 90 days and deleted with its chat. Chat summaries follow the visitor memory days and are deleted with the chat, "Forget me" and the personal data tools. A back in stock request stores the email address and product until 90 days after the email (180 days while waiting); these are included in the personal data tools. When appointments are on, each booking stores the visitor's name, email address, phone number, note, the service and the time; bookings are included in the personal data tools. When HubSpot or GoHighLevel is connected, the plugin keeps the key or token (encrypted), the GoHighLevel Location ID, and for each lead the contact and note IDs, when it was sent, and the HubSpot AI summary if that is on; these are included in the personal data export and removed by the eraser (the eraser reminds you to delete the person there too). Leads you add yourself can have a country and city. When WhatsApp, Messenger or Instagram is connected, the plugin keeps the Meta access token and App secret (encrypted) and saves those chats as conversations and leads (the WhatsApp phone number and profile name, or Meta's ID for the person, and any email or phone the customer writes). Incoming message IDs, and each reply's Meta ID, status and a one-way hash of the customer's ID, are kept 7 days and removed with the conversation. Nothing is sent to Plug ChatBot or NAFCORP. Older chat transcripts saved by earlier versions may also include the visitor's IP address. Daily counts (such as chats opened, leads, clicks, lead form shown and started, and knowledge used in answers) are kept without personal details for up to two years. A short-lived HTTP-only cookie, WordPress transients and browser session storage keep chat state; no PHP sessions are started. Saved conversations are deleted automatically after the number of days set on the Email & logs page (180 by default). Leads stay until you delete them or erase them with the WordPress personal data tools (Tools > Erase Personal Data), which also remove the visitor's conversations. Those tools search by email, so a WhatsApp lead with only a phone number is deleted from the Leads page. Conversations, tickets and leads the team deletes are kept in Recently deleted for 30 days, then deleted for good; the personal data tools include them.

== Features ==

* Select OpenAI or Grok as the active customer chat service
* Configure separate authenticated-encrypted API keys and refresh available provider models from the connected account
* Preview the widget before saving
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
9. Configure your chatbot's Identity, Knowledge Base, and Interface Design.
10. Visit your website and verify that the chatbot is working as expected.

== Screenshots ==

1. Plug Chatbot Customizes AI for your WordPress website.
2. Plug Chatbot Conversation History & Email Notifications for your WordPress site.
3. Plug Chatbot Capture Leads and all conversation with WordPress plugin
4. Plug Chatbot dashboard for WordPress plugin

== Frequently Asked Questions ==

= Do I need both OpenAI and xAI API keys? =

No. Connect the service you want to use for customer chat. Both can be saved so you can switch later.

= Why is a second Grok key used for business files? =

Grok uses a separate document-management credential to organise files used in customer answers. The interface calls this the xAI Management API Key.

= Does Grok use OpenAI business files? =

No. Each provider maintains its own business file library. Choose the provider at the top of the Business Knowledge page before uploading or managing files.

= Are voice replies available with Grok? =

No. Voice replies and extra content safety are shown and executed only when OpenAI is the active customer chat service. Saved preferences are retained when switching providers.

= Is a visitor phone number required? =

No. A visitor name and valid email address are sufficient when visitor follow-up is enabled. The phone number is optional.

= Does this plugin send data to external services? =

Yes. Messages and configured instructions are sent to the active AI provider. Business files are sent to the provider selected on the Business Knowledge page. Optional OpenAI voice and content-safety requests run only when OpenAI is active. Leads go to HubSpot only if you connect HubSpot on the Integrations page. Messages go to and come from Meta only if you connect WhatsApp, Messenger or Instagram there.

= Can team members answer chats without full access? =

Yes. The plugin adds a Chat agent role. Add a user under Users > Add New with that role (or see Email & logs, Email Copies, Team members). Chat agents see only Conversations, Tickets and Appointments, where they can reply, add notes and tags, assign and close chats, and handle tickets and bookings. Deleting, CSV downloads, saved reply and tag management, Settings, the AI Builder, Analytics, Leads and the rest of the site stay with administrators. Uninstalling the plugin removes the role; those users keep their account with no role until you give them another one.

= How does ticket routing work? =

Turn it on in Settings, Ticket routing. Add departments with the words visitors use (for example Sales: price, quote) and the people who answer them. When a visitor asks for a person or leaves a ticket, the chat goes to the department whose words appear most in the visitor's messages (or your default department) and to the available person there with the fewest open chats, up to the limit you set. A private note in the chat says who it went to. Team members can set themselves out of office with a back-on date on the Conversations page; their open chats move to the rest of the team. Chats nobody can take yet are checked again every 5 minutes by a WordPress cron job that runs only while routing is on. No AI is used for this and nothing is sent to another service.

= Can I store conversations in WordPress? =

Yes. New installs save conversations and leads in WordPress so the Dashboard, Conversations and Leads pages work. You can turn this off on the Email & logs page.

== Changelog ==

= 2.2.0 =

* Chat fixes: "ok", "thanks" or "done" no longer end the chat (only a goodbye like "bye" does); questions such as "What are your rules for returns?" are no longer blocked; the visitor's message is saved even when the chatbot declines it; the end-of-chat transcript email includes team replies; a visitor can see and change a booking in the chat after New chat or the next day (a 180-day booking cookie, set only after a booking), or from another browser by typing a 6-digit code sent to the email they booked with; team emails sent from scheduled tasks or WhatsApp, Messenger and Instagram now show the visitor's name and channel; the goodbye and safety replies are in the visitor's language (14 languages); the "model not available" and knowledge connection messages point to the right AI Builder step and can be translated; after End chat the opening message keeps its line breaks; the New chat, export and details-saved messages can be translated; after End chat, Your chats no longer marks the ended chat as Current; New chat shows a message when it cannot start; new tickets are counted in the daily stats; a WhatsApp, Messenger or Instagram message whose answer never finishes is stopped after 3 tries; a Messenger or Instagram reply that is too long ends with "…" and the team gets a note; Waiting for your OK only lists bookings that have not started; time zones read "UTC time" or "UTC+6 time" instead of "UTC+00:00 time"; with no minimum notice, booking emails say changes are possible until the appointment starts; the privacy text and knowledge warning point to AI Builder → Knowledge; an unused chat endpoint that returned the visitor's saved details was removed; the opening message keeps up to 700 characters everywhere.
* Saved replies: use {customer_name}, {agent_name} and {business_name} (buttons add them; the older {name}, {first_name} and {email} still work), up to 200 replies. Visitor details form mode: the first question is answered, then the form opens.
* Integrations: connect GoHighLevel with your own Private Integration token to send leads as contacts with chat notes; HubSpot and GoHighLevel can add appointment and ticket notes; Leads shows "Synced to HubSpot" with a filter; leads you add can have a country and city (also sent as contact details); WhatsApp has "Send a test message".
* AI Builder: change the "Talk to a person" button text, choose the voice model for spoken answers, and mark a day "Open 24 hours" in business hours.
* Knowledge: an "All knowledge" overview in AI Builder (step Knowledge) shows files, site pages, other websites and written answers with a "Needs attention" list and Try again; "Read or edit" shows the text learned from a site page or website page and lets you change it (kept when the page changes or the website is read again, until you go back to the page's own text); Improve answers can write answers for a template that is not live, into that template's own knowledge library.
* Conversations: fix the customer's email and phone from the chat panel (the chat's lead and HubSpot follow, and a team-only line says who changed them); private notes can be edited by their writer or an Administrator and show "(edited)"; in a WhatsApp chat after 24 hours without a customer message, pick an approved template, fill its values, see a preview and send it.
* Chat summaries (AI Builder, Visitor memory): in long chats older messages become a short summary so the chatbot keeps the thread with fewer tokens; with "Returning visitors" the chatbot also knows what a remembered visitor asked last time.
* Playground: Export downloads the test chat as a text file, End chat shows the rating question (test ratings are not saved), a Dark / Light switch for the test chat, voice replies play under each answer when voice is on, and a Quick edit tab to change the name, opening message, starters, instructions, colour and voice, then "Save & test".
* Agent actions (AI Builder, off by default): "Support ticket with Confirm" shows the ticket details in the chat and opens the ticket only after the visitor presses Confirm (marked "Suggested by the chatbot" on the Tickets page). "Customer look-up in HubSpot" emails the visitor a code and shows their own HubSpot details only after the right code. A history of these actions and bookings shows in AI Builder and in each conversation.
* AI summary on tickets and leads: "Write a summary" / "Regenerate" asks your AI service for a short summary of the chat (counts toward the 20 AI summaries a day). The visitor's appointments now show in the Conversations, Tickets and Leads panels.
* Talk to a person (AI Builder, Actions): the chatbot can offer "Talk to a person" by itself when it can't answer, when the visitor asks for a person, seems upset or asks about topics you choose; "Leave a message" when your team is offline. No extra AI call.
* Widget: greeting bubble on every page (AI Builder, Greetings by page; a page greeting wins) and the profile image on the chat button. Optional "Continue on WhatsApp / Messenger / Instagram" buttons for connected apps (AI Builder, Actions); they open wa.me, m.me or ig.me in the visitor's browser only when clicked. "Your chats" in the chat window lists the visitor's past chats (new chat, rename, remove); the list is kept in the visitor's browser storage, as chat ids with a signed token, and removing a chat there does not delete the business's copy.
* Visitor memory can also keep the lead status, email and phone, taken only from the details form and the Leads page, never from the chat (email and phone off by default). New consent choice "Your website decides": your consent tool calls `window.PlugChatBot.setMemoryConsent(true)`.
* Dashboard: lead form funnel (saw the form, started, sent) and an Appointments strip with show rate and a note when many bookings are missed.
* Dashboard: "Knowledge used in answers" card, and Top questions tabs for chats the AI couldn't answer and upset visitors (found from a word list, no AI). Chats handed to your team show these reasons in Analytics.
* Back in stock requests (off until you turn it on in AI Builder, Store): "Notify me" on out-of-stock product cards, a confirmation email first, a daily stock check and one email when the product is back, with a link to stop it.
* Order help (off until you turn it on in AI Builder, Store): customers ask where their order is and see its status, items, total and Track order link in the chat. Logged-in customers see their own orders; anyone else types a 6-digit code emailed to the order's email address. Not on WhatsApp, Messenger or Instagram.
* Shopping in the chat: with a WooCommerce store, the Dashboard shows how many product cards the chatbot showed, how many were opened and added to the cart, offers shown and codes copied, and the CSV export includes them.
* Ticket routing (off until you turn it on in Settings, Ticket routing): departments found from the visitor's words, automatic assignment to the team member with the fewest open chats with a limit per person, out of office with a back-on date, a department filter in Conversations and Tickets, and an auto-assigned note in the chat.
* Team member role: a Chat agent role for team members who answer chats, tickets and appointments without administrator access. Chat agents open Conversations after logging in and do not see deleting, exports, Settings, the AI Builder, Analytics or Leads.
* Team notifications (off until you turn them on in Email & logs, Email Copies): emails for new leads, visitors asking for a person, chats assigned to you and Bad ratings, and a weekly summary. The Conversations menu shows how many chats are waiting, the page title shows the count, and each team member can turn on desktop alerts on the Conversations page.
* Appointment emails (off until you turn them on in AI Builder, Appointments): the visitor gets an email when a booking is received, accepted, declined, changed or cancelled, and a reminder before the time, each with Add to calendar and a change or cancel link; the team gets an email when a visitor books, changes or cancels. The chatbot no longer mentions an email link when these emails are off.
* Ratings in more places (off until you turn them on in AI Builder, step Look): on WhatsApp, Messenger and Instagram the customer gets "Reply 1, 2 or 3" when your team closes the chat, and their reply is saved as the rating; ticket reply emails can end with Bad, Okay and Good links that open a short page on your site where the visitor confirms the rating. Nothing extra is sent to an outside service.
* WhatsApp chats become leads (name and phone from WhatsApp), and Messenger and Instagram chats become leads when the customer writes an email or phone number; the lead shows the app it came from. The conversion funnel now follows website visitors only, as in the PluginChatBot app: steps in order, each as a share of the step before.
* Answers in the chat show numbered links to the web pages they used (pages learned from your site or other websites). Uploaded file names are never shown to visitors; the Playground shows them, marked "only you see this".
* Fixes: AI Builder no longer says bookings and tickets are coming later; new-ticket emails go to your Team email addresses; a template's Knowledge button opens that template; transcript emails show the visitor's and chatbot's names; the visitor details and transcript pop-ups use your brand colour and the light theme; unfinished appointment staff options were removed.
* Channel reporting: Dashboard and Analytics can show one channel (Website, WhatsApp, Messenger, Instagram); Analytics has a "By channel" table with chats, leads, AI results and ratings per channel, and the Dashboard shows ratings by channel; the CSV exports include channels; Leads show the app a lead came from and can be filtered by channel; Integrations and Analytics show messages received, replies sent, delivered, read and not delivered in the last 7 days, from the delivery updates Meta already sends to your webhook.
* Conversations can be filtered by channel (Website, WhatsApp, Messenger, Instagram). The Leads list shows a HubSpot column (In HubSpot, Sending soon, Failed or Not sent) when HubSpot is connected.
* Playground: "Test an action" buttons fill in a sample message for each action switched on (book an appointment, talk to a person, request a call, find a product).
* New Recently deleted page: conversations, tickets and leads you delete are kept for 30 days with everything they had (messages, private notes, tags). Restore one, or delete it for good. Every delete shows an Undo link. Leads can now be deleted from the lead details or several at once.
* New Plug ChatBot menu: Dashboard, Conversations, Leads, Templates, AI Builder, Knowledge, Settings and Email & logs, in the standard WordPress admin style.
* New Templates page: save several chatbots (name, model, instructions, look, lead capture), edit one without changing your live chatbot, set any of them as active, rename, and delete with 30 days to restore. API keys, knowledge, limits and email settings are shared by all templates.
* New AI Builder: set up each chatbot in 8 steps (Basics, Look, Knowledge, Store, Behaviour, Leads & Memory, Actions, Install) with a live preview. Adds a profile image, greetings by page, chat size, answer mode (Strict, Balanced, General), tone, reply length, fallback message, business hours and holidays, qualifying questions, keyword skills, and choosing which pages show the chat.
* New Settings page for the API keys and limits shared by all templates.
* New lead score (0-100, Hot, Warm or Cold) on the Leads page. Your AI service also notes the budget, timeline and need a lead mentions in the chat; they raise the score and show on the Leads page and in the CSV.
* New visitor memory (off by default): with the visitor's consent ("Remember me"), the chatbot remembers their name, preferred contact and what they asked about, for 30 to 365 days, and greets them by name next time. Visitors can say "Forget me" at any time. Covered by the privacy exporter and eraser.
* New Store step for WooCommerce: the chatbot searches your products and shows them as cards with picture, price, sale price, View and Add to cart, compares two products side by side, and shares up to 5 store offers (discount codes) with rules. Includes "Try a search" in the AI Builder.
* Skills can now ask a few questions and then show products, or share a store offer.
* New "PluginChatBot AI" in Settings: use the chatbot without an OpenAI key (free, with a daily and monthly message limit). An own OpenAI key always takes over.
* Knowledge is now managed in the AI Builder Knowledge step: library, answering tools, file upload, Write a Knowledge Page and the file list in one place. The old Knowledge menu link opens that step.
* New "Write a Knowledge Page" in the Knowledge step: turn rough notes into a clear page with your AI service (up to 10 a day), review it, and add it to your knowledge.
* New: every chat message is saved as it arrives, in new conversation, message and lead tables in your WordPress database.
* New Dashboard for the last 7, 30, 90 or 180 days or your own dates: conversations, leads, team reply time, resolved by AI, helpful replies, time saved by AI, trends, a daily chart of new and returning visitors, conversion funnel, top questions, questions the chatbot could not answer, chats passed to your team, topics, busiest hours, where leads came from, starter questions, campaigns (utm_campaign), visitor languages and countries, and recent leads. Export it as CSV.
* New Conversations inbox: reply to visitors yourself, take a chat over from the AI and hand it back, assign chats, set priority, add private notes and tags, use saved replies, see the visitor's details, lead score and earlier chats, and get new messages without reloading. Views for Waiting, Mine, Unassigned, Open and Closed. Your replies show up in the visitor's chat within a few seconds, and while your team has a chat the AI does not answer. Optional "Talk to a person" button in the chat (AI Builder → Actions).
* New Settings tabs for Saved replies (up to 200) and Conversation tags (up to 50, 8 colours): add, edit and delete them, and see how many chats use each tag.
* New "Write an AI summary" in a conversation's Private notes: your AI service reads the chat and saves a short summary for your team as a note (up to 20 a day).
* Conversations inbox now looks like the PluginChatBot app: full-width, chat bubbles, notes and status in the right panel, filter by agent, and "is typing…" both ways (team and visitor).
* After your team hands a chat back to the AI, the AI knows what your team said.
* The "Offer to connect them with a person" skill now works when "Talk to a person" is on: the AI offers a person and the button lights up.
* Chat widget: better keyboard and screen reader support (chat button state, focus goes back to the button on close, Tab stays inside the full-screen chat) and more widget messages can be translated.
* Removed unused old code.
* Code is now split into smaller files in includes/ (no change in how the plugin works).
* New Leads page like the PluginChatBot app: Hot tab, filters (page, topic, came from, dates), sort by name, score, date or status, select leads to mark them qualified, not qualified or back to automatic, export all or only selected leads as CSV, add a lead by hand, and a details panel with the lead score reasons, what they asked about, remembered facts (with Forget) and the chat.
* Leads with a name, email and phone are now qualified automatically, unless your team set a status. Hot, Warm and Cold follow the lead score; marking a lead qualified lifts a Cold lead to Warm.
* New Tickets: when your team is offline (live chat hours in AI Builder → Actions), visitors can "Leave a message", and anyone can "Request a call" with their phone number and the best time. The AI offers these buttons when a visitor asks for a person or a call. Turn this off in AI Builder → Actions.
* New Tickets page: Open, Replied and Closed tabs, search, My tickets, priority, assign, close, reopen and delete. Your reply is emailed to the visitor with WordPress mail (wp_mail) and shows in the chat; you see if the email was sent or failed and can send it again. The menu shows how many tickets are waiting.
* The "Say sorry and open an urgent ticket" skill now works: the ticket the visitor leaves is marked urgent.
* New Playground page: chat with any template (live or not) at desktop or phone width before visitors do, and see the files and pages each answer comes from. Test chats are not saved to Conversations, Leads or the Dashboard. Save up to 30 test questions per template ("should answer and mention these words" or "should say it does not know") and run them all after you change knowledge or settings. A checklist shows what the template has switched on.
* Visitor feedback: after a chat with at least 2 messages, visitors are asked "How was your chat?" (Bad, Okay or Good, with a reason and comment when it was Bad) when they end the chat or your team closes a live chat. Visitors can also mark each AI answer helpful or not helpful. Chats rated Bad show under a new Unhappy view in Conversations with the reason and comment, and the Dashboard shows a Visitor ratings card (share rated Good, AI vs team, reasons) and Helpful replies from the marked answers. Both can be turned off in AI Builder, step Look. Ratings are stored on the conversation in this site's database and included in personal data exports.
* Suggested next questions: up to 3 buttons under each answer with questions the visitor may ask next (in their language); tapping one asks it. Also shown in the Playground. Turn off in AI Builder, step Look.
* Light or dark chat window: choose Dark, Light or Match the device in AI Builder, step Look. A visitor's own choice with the Theme button is remembered in their browser (local storage, no cookie).
* 14 visitor languages: the chatbot's fixed lines (the name/email questions, "someone from our team will reply", the ticket thanks, the rating card and the form and button labels) follow the language the visitor writes in, starting from their browser language: English, Spanish, French, German, Portuguese, Italian, Indonesian, Vietnamese, Arabic, Bengali, Hindi, Chinese, Japanese and Korean. Text you wrote yourself stays as written. The language is worked out on your site from the message text; nothing is sent to an outside service for this.
* Answers show while they are written (OpenAI): words appear one by one instead of all at the end. If your host or browser can't stream, the full answer shows when it is ready, as before. Strict answer mode with a knowledge base does not stream. Turn off in AI Builder, step Look.
* Learn from this site: the chatbot learns your published pages and posts (and WooCommerce products) as text files in its knowledge library. Updated pages are learned again, unpublished or deleted ones are forgotten, and you can leave any page out. Pages with a password, drafts and private pages are never used. AI Builder, step Knowledge.
* Other websites: add a help centre, another site or a sitemap. The plugin reads up to 100 pages of that site (same site only, robots.txt and noindex respected, links followed two levels when there is no sitemap), you tick the pages the chatbot should learn, and it reads them again every day, week or month. If most pages fail on a refresh, nothing is changed. Up to 20 websites and 10 reads a day.
* Improve answers page: questions the chatbot could not answer, answers marked not helpful and AI chats rated Bad for a wrong answer, from the last 30 days. Write the right answer once and it is added to the knowledge library (saving again replaces it). The Dashboard's "Add the answer" opens it for that question.
* New Appointments (off by default, AI Builder step Behaviour): set services and their length, opening hours, time between bookings, how early and how far ahead visitors can book, and whether you approve each booking. Visitors see free days and times in the chat, tap a time, check the details and confirm; they can see, move or cancel their own bookings. A visitor can have up to 2 upcoming bookings.
* New Appointments page: Upcoming, Waiting for OK, Past and Cancelled tabs, search, accept or decline, move to another time (with free times shown), mark completed or missed, cancel with a reason, a private note, add a booking by hand, and CSV export. The menu shows how many bookings wait for your OK.
* New Analytics page: conversations, unique visitors, messages, leads, lead conversion, resolved by AI, helpful replies, handoffs, team reply time and time saved for today, yesterday, 7 to 365 days or your own dates, each compared with the period before. Adds a trend chart, the conversion funnel, results by chatbot and by page, top and unanswered questions, handoff reasons, team performance, visitor ratings (AI vs team, by team member) and tags, with short findings, a list of the chats behind each number and CSV export. Figures are worked out in your WordPress database; nothing is sent anywhere.
* New Integrations page: see and set up live chat with your team, WhatsApp, Messenger & Instagram and HubSpot in one place, for every chatbot template.
* New WhatsApp, Messenger and Instagram channels (off until you connect your own Meta app): the chatbot answers messages with the live template's settings and knowledge, the chats show in Conversations with their channel, and team replies from Conversations are sent to the app. Signed webhook, each message answered once, replies split for the app's length limit, and a line in the chat when Meta does not accept a reply (for example after 24 hours).
* New HubSpot integration (off until you connect it with your own HubSpot key): leads become HubSpot contacts (updated, not copied, when the email is already there), with the chat, page, lead score and details as a note that is updated when the chat ends, and an optional AI summary. Sent in the background about a minute after each change; failed leads are retried and shown with the reason. "Send all leads now" sends your newest 1,000 leads. The Leads page shows each lead's HubSpot state with a link to the contact.
* New Leads page: search, filter by status, mark Qualified or Not qualified, and download a CSV.
* Chats saved by earlier versions are copied into the new pages automatically.
* The privacy exporter and eraser, retention clean-up and uninstall cover the new tables.
* Removed the hover quick-jump menu from the admin sidebar.

= 2.1.6 =

* Security: rate limits now count by visitor IP as well as the browser cookie, so clearing cookies no longer bypasses them.
* Security: new site-wide limits for AI replies per minute and per day, to protect your API credit.
* Security: the transcript email can no longer be used to send email to any address. Reset no longer sends email.
* Security: fixed a link-formatting issue in the chat window that could let unsafe HTML through.
* Security: message length is always limited, even when guardrails are off; empty messages never reach the AI.
* Security: form-mode visitor details are now required on the server too.
* Privacy: removed Google Fonts. The widget uses the visitor's system fonts and makes no third-party font requests.
* Privacy: the privacy eraser now removes every matching conversation.
* Privacy: saved conversations are deleted after a set number of days (180 by default).
* Code interpreter runs only for site administrators unless a developer allows it for visitors.
* Voice replies are off by default on new installs.
* Fixed empty replies on gpt-5 and o-series models.
* Fixed guardrails blocking normal words and answers.
* A visitor's request can no longer switch off the Knowledge Base; admins see a notice instead.
* Fixed saving one Conversation History tab clearing the other tab's settings.
* The widget fits small laptop and phone screens, cannot double-send, and is hidden from the keyboard when closed.
* Widget styles are prefixed so they no longer affect your theme.
* Uninstall now removes all plugin data, including on multisite.

= 2.1.5 =

* Updated WordPress.org release metadata for the 2.1.5 tag.
* Updated Images

= 2.1.0 =

* Rebuilt the full administrator experience with a responsive, card-based interface.
* Rewrote dashboard, settings, conversation, email, and business knowledge content for non-technical business users.
* Added a live widget preview for AI name, welcome message, conversation shortcuts, brand colour, and position.
* Added consistent, accessible information tooltips and status badges.
* Replaced technical business-file storage controls with automatic provider-specific management.
* Added secure `admin-post.php` settings handling with capability checks, nonces, early sanitisation, allowlist validation, and escaped output.
* Upgraded new API-key storage to authenticated encryption while preserving compatibility with existing encrypted keys.
* Added live Grok text-model discovery with a safe fallback list.
* Updated OpenAI voice replies to the current GPT-4o mini TTS model and expanded supported voice choices.
* Kept OpenAI-only voice replies and extra content safety hidden and inactive while Grok is selected.
* Made visitor phone numbers optional across both capture experiences.
* Added a customer-facing AI-generated voice disclosure when voice replies are enabled.
* Removed the legacy PHP-session compatibility shim; frontend state continues through HTTP-only cookies and WordPress transients.
* Improved human-readable error, empty, loading, and success states.

= 2.0.3 =

* Improved provider activation states so API key and model selection are both required.
* Added clean dashboard empty states for unconfigured providers.
* Added local OpenAI and Grok provider logos.
* Replaced persistent helper descriptions with accessible information tooltips.
* Updated the xAI Management API key placeholder.

= 2.0.2 =

* Fixed a frontend fatal error when conversation starters were not yet saved.
* Fixed Grok business file and document listing requests.
* Fixed the xAI Management API Key warning state.
* Improved OpenAI model discovery and surfaced model-loading errors.

= 2.0.1 =

* Added xAI Grok chat integration.
* Added separate OpenAI and Grok integration cards.
* Added provider-specific conversation state and API error handling.
* Added provider-specific business knowledge management.
* Preserved OpenAI settings through an automatic upgrade migration.
* Updated privacy and external-service disclosures.

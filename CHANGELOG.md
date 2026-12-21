# Changelog

All notable changes to Buyback Manager will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Ran a development build before 1.0.0? Clean up after it

Every build before 1.0.0 kept its data in tables named `buyback_*`. 1.0.0 uses tables named `buyback_manager_*` and a new set of migrations, so it installs clean next to anything an earlier build left behind, and nothing has to be reset first. The old tables just sit there unused until you run the upgrade command, which carries your programme over if you want it and removes them. Diagnostics shows a warning while they are there. A fresh install needs none of this.

1. **Back up your database**, or at least every table whose name starts with `buyback_`.
2. **Move to a release.** In SeAT Docker's `.env`, `SEAT_PLUGINS` must name the package alone, `mattfalahe/buyback-manager`, with no branch after it. A development branch pulls unfinished work at every restart, and the command refuses to run until you change it. Then restart SeAT (down, then up). The restart installs 1.0.0 and runs its migrations next to the old tables. It also updates every plugin and library that isn't pinned to an exact version, as any restart does. Without Docker, install it with the steps in the README for SeAT without Docker.
3. **Run the upgrade command**, before you save anything in Buyback's Settings:

   ```
   docker exec -it seat-docker-front-1 php artisan buyback-manager:upgrade-dev-build
   ```

   It lists what the old build left and asks what to do with your programme:

   - **Carry it over** copies the settings, pricing and location rules, appraisals with their keys, contracts, price cache, webhooks, notification log and Programme Access into the new tables, ids included, so the keys sellers already hold keep working and the public page keeps its images. It needs a build that already had appraisal keys (it has a `buyback_appraisals` table) and a 1.0.0 with no programme saved yet. Where an old build held two pricing rules for the same item, the first is kept. A Janice key or webhook URL stored as typed is encrypted on the way. A build from before the pricing chain cached prices by region, so its cache is left behind and prices are fetched again. What 1.0.0 added starts where it changes nothing: anyone can sell, there are no member rates, Open in game is off, and every quote carried over counts as one at public rates.
   - **Start fresh** copies nothing. Set the programme up again in Settings (provider, rates, rules, locations, webhooks, Programme Access and the public page) and upload the public page images again, since they're still on disk but no longer linked. Appraisal keys sellers already hold stop working, so ask them to appraise again. An older, offer-based build can only start fresh.

   Either way it then drops the old tables, deletes their migration records and removes the schedule row of `buyback-manager:expire-offers`, a command that no longer exists. Copying is all or nothing: if it fails, nothing is copied and nothing is removed. `--carry-over` or `--fresh` picks without asking, and `--force` skips the confirmation. Run without `-it`, it asks nothing, so give it both.

> ⚠️ **Have, or had, seat-buyback installed?** Its tables also start with `buyback_`, and its `buyback_contracts` has the same name as the contracts table of Buyback Manager's development builds. The command tells the two apart by seat-buyback's `contractId` column and leaves seat-buyback's tables alone.
>
> If SeAT stopped starting after a development build went in next to seat-buyback's tables (a migration failing because `buyback_contracts` already exists), back up and do step 2. 1.0.0 never touches that table, so SeAT starts again. A build that never finished migrating has no programme to carry over, so the command starts fresh.

<details>
<summary>Exactly what the command removes</summary>

Every table a development build ever made, where it exists: `buyback_settings`, `buyback_pricing_rules`, `buyback_location_rules`, `buyback_appraisals`, `buyback_appraisal_items`, `buyback_contracts`, `buyback_contract_items`, `buyback_price_cache`, `buyback_price_status`, `buyback_sync_status`, `buyback_subscribed_types`, `buyback_webhooks`, `buyback_notification_log`, `buyback_packaged_volumes`, `buyback_programme_access`, `buyback_offers`, `buyback_offer_items` and `buyback_prices`. `buyback_contracts` only when it is a development build's. It never touches a `buyback_manager_*` table, or HR Manager's `hr_manager_buyback_*` tables.

The migration records of every file name a development build ever used, named one by one so no other plugin's record is touched:

```
2026_01_01_000001_create_buyback_settings_table
2026_01_01_000002_create_buyback_pricing_rules_table
2026_01_01_000003_create_buyback_contracts_table
2026_01_01_000004_create_buyback_contract_items_table
2026_01_01_000005_create_buyback_prices_table
2026_01_01_000005_remove_local_pricing_system
2026_01_01_000006_add_manager_core_integration
2026_01_01_000006_add_provider_columns_to_buyback_settings
2026_01_01_000007_create_buyback_price_cache_table
2026_01_01_000007_remove_local_pricing_system
2026_01_01_000008_create_buyback_subscribed_types_table
2026_01_01_000009_create_buyback_offers_table
2026_01_01_000010_create_buyback_offer_items_table
2026_01_01_000011_create_buyback_webhooks_table
2026_01_01_000012_create_buyback_notification_log_table
2026_01_01_000013_add_mode_columns_to_buyback_settings
2026_01_01_000014_add_price_side_to_buyback_pricing_rules
2026_01_01_000015_cleanup_renamed_migration_entries
2026_01_01_000016_add_cache_ttl_to_buyback_settings
2026_01_01_000017_add_contract_target_fields
2026_01_01_000018_add_offer_link_to_buyback_contracts
2026_01_01_000019_add_public_page_fields
2026_01_01_000020_add_public_logo_bg
2026_01_01_000021_add_public_rate_detail_flags
2026_01_01_000022_create_buyback_location_rules_table
2026_01_01_000023_add_public_layout
2026_01_01_000024_add_public_logo_style
2026_01_01_000025_add_nudged_at_to_buyback_contracts
2026_01_08_000001_add_manager_core_integration
2026_01_09_000001_remove_local_pricing_system
2026_02_01_000000_reset_legacy_buyback_schema
2026_02_01_000001_create_buyback_settings_table
2026_02_01_000002_create_buyback_pricing_rules_table
2026_02_01_000003_create_buyback_location_rules_table
2026_02_01_000004_create_buyback_appraisals_table
2026_02_01_000005_create_buyback_appraisal_items_table
2026_02_01_000006_create_buyback_contracts_table
2026_02_01_000007_create_buyback_contract_items_table
2026_02_01_000008_create_buyback_price_cache_table
2026_02_01_000009_create_buyback_subscribed_types_table
2026_02_01_000010_create_buyback_webhooks_table
2026_02_01_000011_create_buyback_notification_log_table
2026_02_01_000012_create_buyback_price_status_table
2026_02_01_000012_update_buyback_pricing_chain
2026_02_01_000013_create_buyback_sync_status_table
2026_02_01_000014_create_buyback_packaged_volumes_table
2026_02_01_000015_create_buyback_programme_access_table
2026_02_01_000016_add_buyback_public_closed_columns
```

And any schedule row for a `buyback-manager:` command this install doesn't have.

</details>

Manager Core needs nothing. Its pricing preference and item subscriptions for Buyback are kept, and Buyback carries on with them.

## [Unreleased]

**Compatibility: backwards compatible.** No migrations. Nothing stored changes, and no review flag is set or cleared on a contract already seen.

### Added
- A contract's page holds the contract against its quote, item by item, when the contract in game does not hold what was quoted: how many of each item were quoted, how many the contract holds, the difference, and what that is worth at the quote's own prices. The page listed only the quote before, so a contract flagged because its items do not match the appraisal never said which items, or by how much. An item the quote never priced shows with no price. One the quote turned away is listed and counts as no difference, as it already did for the flag. A difference SeAT read after the contract was first seen shows too, without a flag, and the page says why.
- Diagnostic's Contract Trace holds the contract against its quote the same way.
- A Details button beside each contract's ID on Contracts. Clicking anywhere else on the row still opens the contract.
- **Help and the README say how to support my work.** I'm an EVE Online Partner, and Help's Overview and the README have my creator code for the EVE Online store.

### Changed
- On a contract's page the item list is called Items as quoted, since it is the quote's lines, kept as the payout record, not what the contract holds.

### Fixed
- The coloured notes in Help put every bold word, link and command on a line of its own. They read as normal text beside their icon now.

## [1.0.1] - 2026-12-05 - Seller Pings and Permissions

**Compatibility: backwards compatible, with one thing to do.** Two migrations add columns to the webhooks and settings tables and two new tables, and change nothing already stored. Every webhook keeps working as it did: none pings the seller or leaves anything out until you tick it. No seller is sent a direct message until an admin switches Seller DMs on and a programme ticks its events. Seller pings and Open in game stay on, as in 1.0.0. Appraisal, My Appraisals and Help now need one of Buyback Manager's permissions, so **give your members a SeAT role with `buyback-manager.view` when you update**, or they lose Appraisal in SeAT. The public page is unaffected and still needs no account.

### Added
- Ping the seller. With SeAT Connector installed, a webhook can mention whoever made the contract, beside its role, on the contract categories you tick (matched, needs review, key did not resolve, completed, cancelled or expired, waiting too long). Any character on an active SeAT account linked to Discord pings that account, alts included, as long as the character's token is still in SeAT. A contract from a seller who is not in SeAT or has no Discord link posts as before without the ping. The ping names the account, so a channel that sees the seller's character learns whose alt it is; leave the seller's character out of a webhook whose readers should not. Pricing problems and the contract feed never ping a seller.
- Message the seller. With SeAT Connector's Discord bot set up, a programme can send the seller a direct message about their contract on the contract events it ticks in its settings. The message names Buyback Manager and the SeAT it came from, says it was sent through SeAT Connector's bot, and carries the programme, contract ID, key, quoted and asked price and what happens next, with a link to the quote page unless the programme hides its public page. Needs review says a director is checking it, never why. Buyback Manager asks SeAT Connector to send it and never reads the bot's token. Any character on an active SeAT account linked to Discord reaches that account, alts included, while the character's token is still in SeAT. A seller with no SeAT account or no Discord link is skipped without a row or a log line. One who takes no direct messages from the server is recorded as refused and not tried again. Each contract gets one message per event.
- A Features tab in Settings, with master switches for Seller DMs, seller pings in channel and Open in game, for every programme at once. Only an admin flips them. Each saves as soon as it is flipped and turns green while on. A switch whose plugin is missing cannot be switched on, and counts as off if the plugin goes. Seller DMs start off.
- Settings says, beside each setting that needs another plugin, whether this server has it: Manager Core on the pricing provider, SeAT Broadcast or SeAT Connector on a webhook's mention, SeAT Connector on Ping the seller, and SeAT Connector with its Discord bot on a programme's seller messages. Ping the seller, a programme's seller messages and Open in game also say when their master switch is off on the Features tab.
- Recent Dispatches has a card for the direct messages sent to sellers: the last 50, with whether each was sent, refused by Discord, failed or skipped, and why. A message is skipped when Seller DMs were switched off, or the seller's Discord link went, while it waited to be sent.
- Pick a member. A webhook's mention holds a role, one member, or one of each. *Pick a member* lists the SeAT accounts SeAT Connector has linked to Discord, by main character, and the webhook list and Routing Map show a member by name.
- Leave details out. Per webhook, tick what its posts leave out: prices, review flags, the seller's character, or the key, market and send-to. It applies to every post the webhook sends, pricing problems and contract feed included.
- Edit a webhook in place. Leave the URL blank and the saved one stays.
- My Buybacks, a page for each member's own sales from every character on their account: buybacks accepted, ISK paid, this month, what is still waiting, the last twelve months, and every contract they made with its programme, key and status.
- Diagnostic > Health Checks has a Seller Pings check: which webhooks ping the seller, whether SeAT Connector is there, and how many members are linked. A Seller DMs check says whether the switch, SeAT Connector and its bot are in place, which programmes send messages, and how the last week's went.
- Help has a Recent changes box, and Plugins & Ecosystem lists seller pings, seller messages and the member picker under SeAT Connector.

### Changed
- Appraisal, My Appraisals, My Buybacks and Help need `view`, `settings` or `admin`. Without one of them, Buyback Manager is not in the sidebar and its pages refuse the account. The public page and the quote links are unchanged.
- The Appraise buttons in HR Manager and Structure Manager open Buyback Manager's Appraisal page, so they need `view` too.
- Holding `view` and named on no programme, Contracts, Statistics and Analytics take a member to My Buybacks with a note saying why, instead of an empty page.
- The permissions say what they now grant. `settings` is called Manage Buyback Programmes, since it reaches only the programmes an admin names you a manager of.
- Buyback Manager announces itself to Manager Core. With Manager Core 1.2.1 or newer, its Diagnostics shows which version is installed and when it last checked in, and its Watchdog warns if Buyback Manager stops loading or a link to it breaks. With an older Manager Core nothing is sent.
- Every page except Settings, Appraisal, Help and Diagnostic sits in a dark page body with a tab naming the page, as the other plugins' pages do.
- Recent dispatches moved from Discord Webhooks to a Settings section of its own, and names each post's webhook and the corporations it covers instead of a webhook number. Diagnostic's list of the last day's dispatches names the scope too.
- Every page has a class of its own on `.buyback-manager-wrapper` for custom CSS, such as `.statistics-page` or `.my-buybacks-page`. Help's Custom Styling lists them. The two classes 1.0.0 had, `.bb-settings-page` and `.bb-contract-page`, are still there.

### Fixed
- Settings failed with "Undefined variable $hubMarkets" for a manager who is not an admin while Manager Core had markets set up.
- The four summary tiles on Statistics showed as plain text with no box, because the stylesheet had no rules for them.
- Test Connection reported a working Manager Core as failed when Manager Core held no Tritanium price, which it keeps only when a programme's rules or quotes name Tritanium. The test now also reads the items Buyback has Manager Core keep at that market, and a provider that answers without a price shows a note instead of a failure. Only prices too old to use still fail, since they mean Manager Core's price refresh has stopped.
- Diagnostic's Notification Testing tab showed no webhooks and no dispatches when opened from its tab, because its data was only read when the page was loaded on that tab. It now loads like the other tabs that fill on demand.
- Diagnostic titled two of its checks "Mc Integration" and "Seat Tables". They read Manager Core Integration and SeAT Tables now.

## [1.0.0] - 2026-12-01 - The Ecosystem Era: Fair Trade

**Compatibility: first release.** A fresh install has nothing to be compatible with. Moving from a development build is forward-only: the upgrade command carries your programme into the new tables and removes the old ones, so back up first, as the steps at the top of this file say.

The first public release of Buyback Manager. It turns a corporation buyback programme into an appraise-then-contract workflow that needs no login from the person selling: they appraise their items, get a single-use key, and paste it into an in-game contract. Buyback Manager detects the contract, resolves the key back to the appraisal, compares the two, and flags anything that does not line up for a director to review. The plugin runs standalone on free Fuzzwork pricing or a Janice key, and treats Manager Core as an optional price provider and cross-plugin event feed rather than a dependency.

### Added

**Appraise-then-contract workflow**
- Appraisal tool that values a pasted item list against a corporation's provider and pricing rules, returning both buy and sell prices per item.
- One paste reader for every provider: inventory, assets and contract copies (also when a chat or editor on the way turned their tabs into spaces), one item per line (`1,000 x Tritanium`, `1000 Tritanium`, `Tritanium 1000`, `Tritanium x1000`), and EFT fits without their loaded charges. The same item on several lines is added up, and lines that name no item are listed back to the seller.
- Every appraisal is stored and returns a short single-use key (for example `bb-zj2cc262`) plus a public, shareable appraisal page with the full breakdown, the key to copy, the contract instructions, and the accepted locations.
- No account, no ESI scopes, and no permission are needed to sell. Signing in is optional: it adds history under My Appraisals, and member rates on a programme that has them.
- Items a programme does not buy, and items nothing could price, are reported back to the seller as not accepted rather than silently dropped or valued at zero, with a prompt to ask for a custom quote on items the programme does not buy.
- Two-tier retention: bulky line-item rows are pruned early while appraisal totals are kept for months of statistics. Housekeeping runs inside the sync cycle, so no extra cron is needed.

**Contract detection and review**
- Three contract-target modes that mirror EVE's contract visibility: My Corporation (whole-corp feed), Specific Corporation (named corp's feed), and Specific Player (the designated character's personal feed).
- Each contract keeps the target it was sent to. Changing a programme's target applies to new contracts; one already open is still followed, posted to Discord and credited in HR Manager as where it actually went.
- Detection by appraisal key in the contract Description. A contract with no key is ignored, keeping unrelated contracts out of the list.
- Every matched contract is compared against its appraisal and flagged when the asked price drifts past the corporation's tolerance (with the direction reported), the quote was already stale, the items do not match, the key had been reused, or the contract was created outside the accepted locations.
- No price check under 1,000,000 ISK. EVE drops the cents of a contract price, so on a small quote the cents alone would break any tolerance. When the quote, less the haul fee where the contract was made, and the asked price are both under 1,000,000 ISK, the difference is recorded and shown but not flagged. Quotes and the contract price to copy still keep their cents.
- A contract's page puts the quote, the asked price and how far apart they are, the items and the m3 at the top, then the review flags, who sold it and when. A Details button beside the appraisal key opens the appraisal it was quoted from: each line with its market price and rate, whether it used member or public rates, when it was quoted, and the haul fee and total. When the appraisal's lines or the appraisal itself have been pruned, the window says so, and the contract keeps its own copy of the items.
- Who can sell, per programme: anyone (the default), or members only. A contract from outside the members is tracked and flagged for review, never refused. The seller's corporation is the one the contract was issued from; its alliance comes from SeAT, then EveWho, then zKillboard, and a seller none of them can place is flagged as unverified.
- A contract quoting a key that matches no appraisal of the corporation is listed for review under "Key matched nothing", with no quote, and kept out of every total.
- Completion, cancellation and expiry tracking. A contract that already finished when the sync first sees it is announced in the same pass. One left to expire is announced once its expiry is an hour behind, and is still read for a week after, so a late update from SeAT still lands.
- Idle-contract reminder when a matched contract is left unaccepted past the corporation's auto-nudge window (0 disables). A contract past its expiry is never nudged.
- The Contracts list shows when each programme's contracts were last read, and filters for contracts awaiting acceptance, needing review, whose key matched nothing, and expired.
- CSV export of the filtered contracts list, including asked price, deviation and review flags, honouring the same per-user corporation visibility as the on-screen list.
- Open in game: a button beside the contract ID, on the Contracts list and on a contract's page, opens that contract in the EVE client of the character you pick. It uses ESI's `esi-ui.open_window.v1`, which Buyback Manager adds to the scopes SeAT offers without changing SeAT. It is off until turned on per programme, and an admin then adds the scope to SeAT's SSO profile. Characters pick it up when their user logs out of SeAT, logs back in with their main and links their alts again. Until then the button is grey with a warning, and a banner over the contracts says what to do. Settings shows whether the default profile asks for the scope and how many characters hold it. ESI can only say the request was sent, so the button reports "Sent to" the character, and a button that copies the contract ID is always there.

**Members and member rates**
- Each programme names its members once: the corporation that runs it, or one alliance. Membership goes by SeAT account. A player with any character in the group is a member, and so is every other character on their account.
- On a members-only programme, or a quote at member rates, an alt outside the group is flagged as a member's alt, with the name of the character it belongs to and their group, so a director sees whose it is.
- A member bonus, in points on top of every rule: with 5 points, a 90% rule pays members 95%. Never more than 100%. A 0% rule stays 0%, an excluded item stays excluded, and a rule at 100% or more is unchanged.
- Members appraise on the Appraisal page in SeAT. It looks like the public page, shows the member rates with the public ones beside them, and has a picker when there is more than one programme. A signed-in player who is not a member gets the public rates and a note saying so.
- The public page never shows member rates. With a bonus set it tells members to log in to SeAT for theirs, with a link to the members page.
- Every quote keeps which rates it used. A member-rate quote contracted by someone outside the group is flagged, and the contract's page and Discord post say so.
- On a members-only programme the public page and every appraisal link say that anyone else can still contract, and that a director decides whether to accept.

**Pricing**
- Three providers: Fuzzwork (free, at Jita, Amarr, Dodixie, Hek or Rens, each at its main station, or at any region), Janice (API key, at the same five hubs), and Manager Core (offered only when it is installed, at any market added there, citadels included).
- Both-sides pricing so a rule can apply its percentage to the buy price, the sell price, or the midpoint.
- Each price comes from the provider, then from a fallback provider when the provider fails outright or cannot answer for an item, then from the last cached price. The fallback prices at the same market, or at Jita when it cannot price there.
- An optional Jita fill: at another market, a side with no orders takes Jita's price.
- Local price cache per market for Fuzzwork and Janice answers, reused for a per-corp TTL. Manager Core keeps its own prices and is read on every quote.
- An item nothing can price is listed as not accepted with "no market price", and the quote notes where its prices came from when they did not all come from the provider.
- A thin-market guard per corporation (10% by default, 0 turns it off). When the best buy order stands more than that above Fuzzwork's average of the top 5% of buy orders, the item is priced at the average instead, marked "thin market" on the quote, and counted in the quote's note. Only lines paid on the buy side or the midpoint change. Only Fuzzwork prices are guarded, asked directly or through Manager Core: the figures Janice and Goonpraisal send under that name can sit far under the market, so their prices stand at the best buy order.
- Hamsters on the appraisal page and the public page while a quote is priced: one of four scenes, picked at random each time, up for at least three seconds with a line that changes every few. Another one beside the paste box waits for loot and counts the lines as they are pasted, also one of four at random. When no provider answered at all, so nothing could be priced, they are out of coffee and the seller is asked to try again in a few minutes, rather than being told the items have no market price. Still for anyone whose system asks for less motion.
- Test Connection on the Settings form prices Tritanium at the chosen market without saving anything. A saved Janice key is never shown again, and it is stored encrypted with your app key, as are the Discord webhook URLs. If the app key ever changes, enter them again.

**Pricing rules**
- A single Pricing Rules page holding the default rate, the price exceptions and the buyback exclusions, with new rules filed into the block they belong to.
- Per-item, per-group, and per-category rules. A rule for the exact item decides; otherwise an exclusion on its group or category wins, then group > category > default.
- A finder on the rule form: type an item, group or category by name or ID to see which group and category an item sits in, and pick one to fill in the rule.
- Per-rule price side (buy, sell, split) and the ability to exclude an item from buyback entirely.
- Two programme modes: buy everything at the default rate, or buy only the items listed as price exceptions, with everything else reported to the seller as not accepted.
- Paying on what ore refines into: a rule ticked to refine values each item it covers at the minerals it reprocesses into, with the rule's rate and price side applied to the minerals. It refines at the programme's refining yield, set next to the default rate and 90% until changed, or at a yield of the rule's own. The programme's yield reaches only ore, ice and moon ore; anything else refines only at a yield set on its rule. The recipes and batch sizes come from SeAT's SDE, only the minerals are priced, and the quote marks each refined line with its yield. A refined line counts as thin when one of its minerals was.
- A name per rule for sellers, shown instead of EVE's on the public page's rates and most wanted list and on each quote line the rule prices, with EVE's name kept beside it on the Pricing Rules page.

**Location restrictions**
- Optionally restrict buyback to specific regions, constellations, systems, stations, or citadels, mixed freely (a region covers everything inside it). An empty list accepts any location. A station or citadel in the list matches by its id, so a citadel SeAT has no record of still counts.
- An entry can name who owns the structure. A region, constellation or system with an owner takes only that corporation's structures inside it, so "3AE-CP, owned by us" leaves out everyone else's structures there, and Anywhere takes one corporation's structures wherever they are. The owner is the programme's own corporation, the contract target, or any corporation SeAT knows. Ownership comes from the owner's own structure list in SeAT, then from the owner a character's lookup recorded, and a structure whose owner SeAT cannot tell counts as outside the entry. NPC stations never match an owner.
- Add Structures from a System lists every structure SeAT knows in a system, with its owner, to tick several at once as entries of their own.
- Contracts created outside the accepted locations are tracked and flagged for review rather than dropped, and the accepted locations are shown on the public page and every appraisal page. A searchable picker resolves names from the SDE.
- A haul fee per accepted location, in ISK per m3 of what is sold, never more than the quote. The narrowest entry a location falls under sets its fee, so a station's own beats its region's, an owner's entry beats the plain one for the same place, and Anywhere comes last. Every quote shows its total m3 and the contract price at each location with a fee, the public estimate too, and the appraisal page has a copy button for each. A contract is checked against the price for where it was made, and its haul fee is kept on the contract, shown on its page and in its Discord posts, and sent with its events.
- Ships, capital modules and containers count at their packaged volume. SeAT keeps CCP's full static data on disk when it updates its SDE, and Buyback Manager reads the packaged volumes from it once for each build: every item type in a group where anything repackages. Everything else hauls at the volume SeAT already has. ESI's public type endpoint is asked only for an item newer than SeAT's copy, once per item type in a queued job and never while a quote waits, and that item's quote counts it assembled and says so. Without SeAT's copy, ships are looked up through what Janice sends with its prices, then ESI.
- Volumes for whoever hauls: each quote line shows its m3, each contract keeps the m3 it carries (from its own items, or the quote's until SeAT has read them), and the Contracts list, the contract's page, the CSV export, Statistics and Analytics show it.

**Discord notifications**
- Per-corporation or global webhooks with eight subscribable categories (Contract matched, Needs review, Key did not resolve, Buyback completed, Cancelled or expired, Waiting too long, Pricing problems, Contract feed).
- A Contract feed alert when SeAT can no longer read the contracts made to a programme's target (no token with the contracts scope, or the sync keeps failing), and again when it can, once per change.
- A Pricing problems alert when a corporation's price provider stops answering and again when it answers, once per change rather than on every quote, saying what the quotes use meanwhile.
- Flagged contracts announce the quoted value, the asked price, the percentage difference and the reasons in one message.
- Role mentions via a picker that reads detected Discord roles from the SeAT Discord integration.
- A Notification Routing Map showing which webhook announces which category.
- De-duplicated, per-webhook rate-limited delivery, and a contract's first sighting fires exactly one of matched, needs review or key did not resolve.
- A post Discord refuses, or one held back by the rate limit, is sent again on the following syncs, up to three tries within a day.
- A Test button on each webhook posts a sample to that webhook alone, whatever it subscribes to, and says what Discord answered.

**Manager Core integration (optional, 1.2.0 or later)**
- Automatic detection of Manager Core 1.2.0 or later, with a clean standalone fallback when it is absent. An older Manager Core is left alone as if it were absent, and Help, Settings and Diagnostics say it needs updating.
- Manager Core as the price provider or the fallback provider, for any market added there. Before a quote, the items it has not priced yet are subscribed with an immediate fetch and the page waits up to 20 seconds for them, so the corporation's provider prices them. Whatever has not arrived by then is priced by the fallback provider for that quote, which says Manager Core is fetching it. An item it was asked for a while ago and still has no price for is not waited on, since it has no orders there.
- A Manager Core price over 8 hours old, which means its refresh has stopped, is priced by the fallback instead, logged, and named in the quote's note. When the fallback has no price either, the old one is kept.
- Each corporation can pick the provider Manager Core prices its market through: the market's own, or MCPraisal, Fuzzwork, Janice or Goonpraisal where Manager Core can price that market with it. Manager Core keeps those prices for Buyback apart from the market's own, so corporations on the same market can price through different providers. The form says why a provider cannot be used at a market, and Settings and Diagnostics flag one that stops working.
- The items a corporation's item and group rules name are subscribed when the rule is saved, so their first quote is Manager Core's price.
- Every subscription is sent to Manager Core again once a day, so one it lost comes back. A market, or a provider at one, that no corporation prices through any more has its items dropped, and what another corporation still uses keeps them.
- The Settings form lists Manager Core's enabled markets, and says so when the installed Manager Core reports that its provider for one prices it somewhere else, such as Fuzzwork pricing a citadel at Jita 4-4.
- Registration in Manager Core's pricing preferences so an admin can override the market, and the provider, centrally for every corporation, with the Settings page saying when an override is in force.
- Events for other plugins: `buyback.contract.matched / flagged / unmatched / completed / cancelled / expired / nudge`, sent through Manager Core's topics, which check each one and key it on its contract.

**Public landing page**
- An optional per-corporation public page at `/buyback/{name}` that advertises rates, runs the no-login appraisal, issues keys, and shows config-driven contract instructions. The name is whoever the contracts go to: the corporation's ticker, the receiving corporation's ticker or typed name, or the receiving player's name. A link with the corporation's own ticker still leads there, and an appraisal link opens by its key whatever name is in front.
- While the page or the programme is off, the page and every appraisal link show a closed notice: temporarily closed or permanently closed, each with its own hamster scene, and the corporation's own message or a default one. Or the URL returns 404, for a corporation that would rather not show it has a programme.
- Brandable per corp: uploaded background and logo (dark box, no box, or white square), accent colour, dim overlay, headline, blurb, footer, and a stacked or side-by-side layout. Images stream from the app origin, so they need no `storage:link` and satisfy a strict content-security policy.
- The blurb keeps its line breaks and takes simple formatting, from buttons on the field or typed: bold, italic, headings, bulleted and numbered lists, and links. Nothing else typed there becomes markup on the page.
- The name under the logo is whoever the contract goes to, like the link: the corporation's ticker, the receiving corporation's ticker or name, or the receiving player's name.
- Configurable rate display: a "most wanted" flag for featured items, an option to list every non-excluded rule, and an option to show the provider and market and each rule's price side. With that option on, the estimate and the appraisal page name them too.
- The appraisal page says when the quote was made and until when it holds. After that it warns that a contract made with it is flagged for a director to check against today's prices.
- Copy buttons on the appraisal page for the key, the contract price to the cent, and who to contract to.
- The appraisal page shows what became of the contract that used its key: received, paid, expired, cancelled or declined. Anyone with the link sees the state and its date, never who issued or accepted the contract.
- A ticker a closed corporation still holds finds the corporation that runs the programme, and the page settings warn when another programme's link has the same name.

**Analytics**
- A dedicated Analytics page covering ISK paid, most-bought items, groups and categories, top sellers, a quote-to-payout conversion funnel, and a breakdown of why contracts were flagged.
- A "quoted but never sold" ranking that surfaces items priced but not contracted, limited to the appraisal item-retention window and labelled as such.

**Diagnostics**
- Appraisal funnel health, orphaned appraisal-item detection, and a retention check that flags when the prune has stopped running.
- An admin-only Diagnostic page (not in the sidebar) with Health Checks, Master Test, System Validation, Settings Health, Data Integrity, Contract Trace, and Notification Testing tabs.
- A Contract Trace tab that walks a single contract through the pricing and matching pipeline, with its asked price, the difference from the quote, whether the price check applies to it, and its review flags.
- A price provider health check showing how each corporation's provider last answered, and Settings Health issues for a provider or fallback that cannot run.
- A Contract Sync check per programme: when its contracts were last read, and the last error.
- A Member Rates check listing each programme's bonus and member group, and an Open in game check: whether SeAT lists the scope, whether its default profile asks for it, and how many characters hold it.
- A Structure Owners check: for each corporation an owner's location entry names, whether SeAT has its own structure list or only owners recorded by character lookups, and a warning when it knows none of its structures.
- An Item Volumes check: how many locations charge a haul fee, which build of SeAT's static data SeAT has and which Buyback Manager has read, and how many item types came from Janice or ESI.
- Manager Core is asked through its bridge, never read from its tables: what Buyback published to it in the last day, and how many items it holds for Buyback against the local ledger.
- A Sync Now action to run a detection pass on demand.

**Help & operations**
- A Help & Documentation page in the sidebar covering the full workflow, pricing, rules, locations, analytics, detection modes, notifications, Manager Core, the public page, custom CSS styling, permissions, commands & configuration, and troubleshooting.
- A Plugins & Ecosystem page in Help listing the plugins Buyback Manager works with (Manager Core, HR Manager, SeAT Broadcast, SeAT Connector), each marked installed or not on your server, and Key features showing what each missing one takes away. The search covers every section, not only the open one.
- One scheduled job registered automatically: `buyback-manager:sync-contracts` (every 15 minutes), which also handles housekeeping. It is added only when missing, so a cron you change is kept on every update.
- `buyback-manager:upgrade-dev-build`, run once by hand to move off a development build from before 1.0.0: it carries the old programme over or starts fresh, then removes the old tables. It refuses to run while SeAT is set to install a development branch, and Diagnostics warns while old tables are left.
- Three permissions and Programme Access. An admin names each programme's managers and viewers, as SeAT accounts or whole SeAT roles. A manager needs `buyback-manager.settings` and changes only the programmes they are named on; a viewer needs `buyback-manager.view` and sees only theirs. Having a character in a corporation grants nothing, so a member can run a buyback under an alt corporation without reaching the main one's. `buyback-manager.admin` covers every programme, adds and deletes them, names who runs them, and has the global webhooks and the Diagnostic page. Programme Access and Settings Health mark a name that lacks its permission or has left SeAT.
- Appraisal and My Appraisals are in the menu for every logged-in user, since neither needs a permission.
- The programme form is grouped by what each field does: who runs it, Contracts, Sellers and member rates, and Records. The add form and the edit window match.

### Tests

- Unit tests for the price chain, each provider's answer, the paste reader, the pricing rules, refined value, the thin-market guard, location rules and who owns a structure, haul fees and the volumes they are charged on, the contract sync against SeAT's contract tables, who counts as a member and what member rates pay, the scope Open in game adds to SeAT's list and whether SeAT asks for it, webhook delivery and retries, the upkeep of Manager Core subscriptions, the public page's link lookup and key status, and what Help says each other plugin adds, and checks on the source itself: Blade directives closed the way Blade reads them, routes and views that exist, migrations named as they should be and running on an empty database, the docs keeping up with the commands, and nothing writing to SeAT's tables. They need no SeAT and no MySQL, and run on every push on PHP 8.1 to 8.4.

[1.0.0]: https://github.com/MattFalahe/Buyback-Manager/releases/tag/1.0.0

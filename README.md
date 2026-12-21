# Buyback Manager

A buyback programme for [SeAT](https://github.com/eveseat/seat) 5.x. Let your corporation buy items at a configurable percentage of market value, with an appraise-then-contract workflow that **needs no login at all** for the person selling.

Buyback Manager works standalone on free Fuzzwork pricing or your own Janice key. [Manager Core](https://github.com/MattFalahe/manager-core) is optional: once 1.2.0 or later is installed it can be picked as the price provider, for its markets and citadels, and other plugins can follow buyback events through it. Nothing here requires it.

> **Mental model:** an appraisal is a price quote with a receipt number. The receipt number (the appraisal key) is how an in-game contract is matched back to the quote it came from, so you can tell whether the seller asked for what you actually offered.

---

## How it works

1. A seller pastes their items into the **Appraisal** tool, or into the public page with no account at all: an inventory, assets or contract copy, one item per line, or an EFT fit.
2. They get a valuation plus a short single-use **appraisal key** (for example `bb-zj2cc262`) and a shareable page with the full breakdown.
3. They create an in-game item exchange **contract** to the target you name, set the price to the quoted value (less the haul fee where one comes off at the location they contract from), and paste the key into the contract's **Description**.
4. Buyback Manager **syncs contracts** on a schedule, resolves the key back to the appraisal, and compares the two.
5. A clean contract is announced normally. Anything off is **flagged for review** with the reason, so a director checks it before paying.

A contract with no key in its Description is ignored, which keeps unrelated and deleted contracts out of the list.

---

## Features

### 🔑 Appraise-then-contract, no login needed
- Every appraisal returns a single-use key and a public, shareable appraisal page.
- No account and no ESI scopes are needed to sell, and the public page never makes anyone sign in. Inside SeAT, Appraisal and My Appraisals need the `view` permission. A seller's account is found rather than declared: when a contract is picked up, its issuing character is resolved back to a SeAT account, so a player who appraised as a guest still gets it filed under **My Appraisals**. Sellers with no SeAT account show as a guest.
- Two-tier retention keeps months of totals for statistics while pruning the bulky line-item rows early. Housekeeping runs inside the sync cycle, so there is no extra cron.

### 🔍 Checked, not guessed
The quote is a reference, not a price lock. Every contract is compared to its appraisal and flagged when something does not line up:
- the asked price drifts past your tolerance from the quote, less the haul fee where it was made (with the direction, so asking *more* stands out). Where the quote and the asked price are both under 1,000,000 ISK the price is not checked, since EVE drops the cents of a contract price
- the quote was already stale when they contracted
- the contract's items do not match what was priced
- the key had already been used
- the contract was created outside the locations you accept from
- the seller is outside **Who can sell**: a programme buys from anyone by default, or from its members only. The seller's alliance comes from SeAT, then EveWho, then zKillboard; a seller none of them can place is flagged as unverified
- a quote made at member rates was contracted by someone who is not a member

Nothing is refused. A flagged contract is still tracked, and a director decides.

Each contract has its own page: the quote against the asked price, the items and m3, the review flags, who sold it and when. **Details** beside the appraisal key opens the appraisal it was quoted from, with its lines, rates, member or public rates, when it was quoted, and the haul fee.

### 🤝 Member rates
- Name your members once per programme: the corporation that runs it, or one alliance. Membership goes by SeAT account, so a player with any character in the group sells as a member on every character they have. On a members-only programme, or a quote at member rates, an alt outside the group is flagged with the name of the member it belongs to.
- A **member bonus** in points on top of every rule: with 5 points, a 90% rule pays members 95%. Never more than 100%, a 0% rule stays at 0%, and an excluded item stays excluded.
- Members appraise on the **Appraisal** page in SeAT, which looks like the public page and shows their rates beside the public ones. Anyone holding `view` who is not a member gets the public rates there, with a note saying so.
- **My Buybacks** shows each member their own sales, from every character on their account: how many were accepted, the ISK paid, this month's, what is still waiting, and each month of the last year, above every contract they made.
- The public page never shows member rates. With a bonus set, it tells members to log in to SeAT for theirs.

### 🎮 Open in game
- An **Open in game** button beside each contract ID opens that contract in the EVE client of the character you pick. Off until you turn it on per programme.
- It uses ESI's `esi-ui.open_window.v1`. Buyback Manager adds the scope to the list SeAT offers, without changing SeAT; an admin adds it to the SSO profile under Settings > SSO, and each user logs out and back in with their main, then links their alts again.
- Until a user's characters hold the scope, the button is grey with a warning and a banner over the contracts says what to do. A button that copies the contract ID is always there.

### 🎯 Three contract-target modes
Pick who receives the contracts, matching EVE's own visibility rules:
- **My Corporation** (visible to the whole corp): scans your corporation's contract feed.
- **Specific Corporation** (visible to that corp's directors): reads the named corporation's feed.
- **Specific Player** (visible only to the receiver): reads the designated character's personal feed.

### 💰 Flexible pricing
- Providers: **Fuzzwork** (free, no key, at Jita, Amarr, Dodixie, Hek, Rens or any region), **Janice** (API key, at the same five hubs), or **Manager Core** (offered only when 1.2.0 or later is installed, at any market added there, citadels included, through a provider each corporation picks).
- Both-sides pricing (buy and sell per item) so rules can apply to either side of the spread, or the midpoint.
- Each price comes from the provider, then from a fallback provider when the provider fails outright or cannot answer for an item, then from the last cached price. Fuzzwork and Janice answers are reused for a per-corporation cache TTL.
- An item nothing can price is listed as not accepted with *no market price*, never valued at zero, and a quote says where its prices came from when they did not all come from the provider.
- A **thin-market guard** on Fuzzwork prices, asked directly or through Manager Core: when the best buy order stands more than a set margin (10% by default) above the average of the top 5% of buy orders, the item is priced at that average and marked on the quote, so one lone order can't inflate a quote.
- Hamsters while a quote is priced, on the appraisal page and the public page: one of four scenes at random, up for at least three seconds. Another one beside the paste box waits for loot and counts the pasted lines. When no provider answered at all, they are out of coffee and the seller is asked to try again shortly.
- A **Pricing problems** Discord alert when the provider stops answering and again when it answers, once per change rather than on every quote.
- **Test Connection** prices Tritanium at the chosen market before you save. With Manager Core it also reads the items Buyback has Manager Core keep at that market, since Manager Core holds prices only for items a plugin asked it to keep. A provider that answers without a price shows a note, not a failure. A saved Janice key is never shown again, and it is stored encrypted with your app key, as are the Discord webhook URLs.

### 🧮 Pricing rules
- One page holds the **default rate**, the **price exceptions** and the **buyback exclusions**, and a new rule lands in whichever block it belongs to.
- Override the default rate per **item**, **group**, or **category**. A rule for the exact item decides. Otherwise an exclusion on its group or category wins, then group > category > default.
- Two programme modes: buy **everything** at the default rate, or buy **only the items you list** as exceptions, with everything else reported to the seller as not accepted.
- Each rule picks the price side: `buy`, `sell`, or `split`. Rules can also exclude an item entirely, and excluded items are reported to the seller instead of silently dropped.
- **Refined value** for ore, ice and moon ore: give a rule a refining yield and each item it covers is valued at the minerals it reprocesses into at that yield, with the rule's rate and side applied to the minerals. Recipes come from SeAT's SDE.
- Groups and categories come from EVE's own item database, and groups are narrower than their names suggest: a category such as *Charge* covers all ammunition, while covering "all missiles" takes several group rules. Faction and Tech II variants frequently sit in their own group, so confirm which group an item really belongs to before relying on a group rule. If an appraisal prices an item at your base percentage, no rule matched it.

### 📍 Location restrictions
- Optionally restrict buyback to specific **regions, constellations, systems, stations, or citadels**, mixed freely, since a region entry covers everything inside it.
- Name an **owner** to take only one corporation's structures: inside a region, constellation or system, or anywhere. Yours, the contract target's, or any corporation SeAT knows. Pick several structures at once from a system's list.
- Contracts from anywhere else are flagged for review, and the accepted locations are shown on the public page and every appraisal page. A searchable picker resolves names from the SDE.
- **Haul fees** per location, in ISK per m3. Every quote shows its m3 and the contract price at each location with a fee, and a contract is checked against the price for where it was made. The narrowest entry a location falls under sets its fee.
- Ships, capital modules and containers count at their packaged volume, read from the copy of CCP's static data SeAT keeps when it updates its SDE. ESI is asked only for an item newer than that copy, once per item type in the background, and that item's first quote counts it assembled and says so.
- Every quote shows each line's m3, and each contract keeps the m3 it carries, shown in the Contracts list, on the contract's page, in the CSV export and in Statistics and Analytics.

### 🔔 Discord notifications
- Per-corporation or global webhooks with eight subscribable categories, including Pricing problems and Contract feed, which warns when SeAT can no longer read the contracts made to your target.
- A role, a member, or one of each to mention, picked from your SeAT Discord integration, plus a Routing Map that shows which webhook announces which category and who it mentions, and a Recent Dispatches list naming the webhook and scope behind each post.
- With SeAT Connector installed, a webhook can also ping the seller on the contract categories you tick, by mentioning them in the channel post. A contract from any character on a member's account linked to Discord pings them, alts included; one from someone not in SeAT posts without the ping. The ping names the account, so a channel that sees the seller's character learns whose alt it is; leave the seller's character out of a webhook whose readers should not.
- With SeAT Connector's Discord bot set up, a programme can also send the seller a direct message about their own contract, on the events it ticks. The message names Buyback Manager and your SeAT, carries the seller's own figures and what happens next, and goes through SeAT Connector's bot, whose token Buyback Manager never reads. Any character on a member's linked account reaches them, alts included. Sellers not linked to Discord are skipped quietly, and Recent Dispatches lists every message tried and whether Discord delivered it. It stays off until an admin switches it on.
- A Features tab in Settings holds master switches for seller DMs, seller pings and Open in game, for every programme at once. Only an admin flips them, each saves as it is flipped, and one whose plugin is missing stays off. Every setting that needs another plugin says whether this server has it, and a setting whose master switch is off says so.
- Each webhook can leave prices, review flags, the seller's character, or the key, market and send-to out of its posts, and can be edited in place.
- De-duplicated and rate-limited delivery, and a contract's first sighting fires exactly one of matched, needs review or key did not resolve. No double pings.

### 🌐 Public landing page
- An optional per-corporation page at `/buyback/{name}` that advertises your rates, runs the no-login appraisal, and issues keys. The name is whoever the contracts go to: your ticker, the receiving corporation's ticker, or the receiving player's name.
- Switched off, it says the buyback is temporarily or permanently closed, with a hamster scene for each and your own message (or a default one), so a seller with an old link isn't left guessing. A 404 is still there if you'd rather not show you have a programme.
- Brandable per corp: uploaded background and logo (dark, no box, or white square), accent colour, dim overlay, headline, blurb, footer, and a stacked or side-by-side layout. Images are served from your own server, so they need no `storage:link` and satisfy a strict content-security policy.
- The blurb keeps your line breaks and takes simple formatting from buttons on the field: bold, italic, headings, bulleted and numbered lists, and links.
- Configurable rates: flag "most wanted" items, optionally list every rule, and optionally show the provider and market and each rule's price side.
- Each appraisal page says when the quote was made and until when it holds, has copy buttons for the key, the contract price to the cent and who to contract to, and shows what became of the contract that used the key (received, paid, expired, cancelled or declined), never who issued or accepted it.

### 📊 Analytics
- A dedicated Analytics page: most-bought items, groups and categories by ISK paid, top sellers, and a quote-to-payout funnel showing how many appraisals turned into sales.
- A breakdown of why contracts were flagged for review, so you can fix the cause rather than the symptom.
- "Quoted but never sold" ranks the items people were priced for and walked away from, which usually means the rate is not competitive.

### 🩺 Diagnostics
- An admin-only Diagnostic page with Health Checks, Master Test, System Validation, Settings Health, Data Integrity, Contract Trace, and Notification Testing.
- Health Checks shows how each corporation's price provider last answered, and Settings Health lists any provider or fallback that cannot run.
- The Contract Trace tab walks a single contract through the whole pipeline, with its asked price, the difference from the quote, whether the price check applies to it, and its review flags.
- Health Checks also lists each programme's member bonus, and says whether Open in game can work: whether SeAT lists the scope, whether its default profile asks for it, and how many characters hold it.
- Health Checks shows which webhooks ping the seller and on which categories, and warns while SeAT Connector is missing or no member has linked a Discord account, since no seller can be pinged then. A Seller DMs check does the same for direct messages, with how the last week's went.

### 📖 In-app help
- A full Help & Documentation page in the sidebar covering every surface above.
- A Plugins & Ecosystem page in Help showing which of the plugins Buyback Manager works with are installed on your server, and what each missing one takes away.
- Every page has a class of its own for custom CSS, and Help's Custom Styling lists them.

---

## Compatibility

| Requirement | Version |
|---|---|
| PHP | ^8.1 |
| SeAT | ^5.0 (`eveseat/web`, `eveseat/services`) |
| Laravel | ^10.0 |
| Manager Core | Optional, 1.2.0 or later (`mattfalahe/manager-core`) |
| SeAT Connector | Optional, for seller pings and picking members to mention (`warlof/seat-connector`), and with its Discord driver's bot set up, for direct messages to sellers |

---

## Installation

### SeAT on Docker

1. Add the package to `SEAT_PLUGINS` in the `.env` beside your `docker-compose.yml`, comma separated from any plugins already there:

   ```env
   SEAT_PLUGINS=mattfalahe/buyback-manager
   ```

2. Restart the stack. The containers install the plugin, run its migrations and add its schedule as they start:

   ```bash
   # Take the stack down
   docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml down

   # Bring the stack back up
   docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml up -d
   ```

### SeAT without Docker

```bash
composer require mattfalahe/buyback-manager
php artisan vendor:publish --tag=seat --force
php artisan migrate
php artisan db:seed --class=BuybackManager\\Database\\Seeders\\ScheduleSeeder
php artisan view:clear
```

The sidebar entry and permissions register on their own.

---

## First-run configuration

1. Open **Buyback Manager > Settings** and add the corporation that will run the programme, then give your members a SeAT role with `buyback-manager.view` so they can appraise in SeAT.
2. Choose a **contract target** (My Corporation, a specific corporation, or a specific player).
3. Pick a **pricing provider** and set the base percentage (default 90%).
4. Optionally name your members and a member bonus under **Sellers and member rates**, and turn on **Open in game**.
5. Optionally add **pricing rules**, **locations**, and a **Discord webhook**. To message sellers on Discord, switch on **Seller DMs** on the **Features** tab and tick the events in the programme's settings.
6. Enable the setting, then run an **Appraisal** to confirm prices and that you get a key back.

> **Player target mode** reads a personal contract feed, so the designated character must be registered in SeAT with a token carrying the `read_character_contracts` scope.

---

## Permissions

| Permission | Grants |
|---|---|
| `buyback-manager.view` | For members: Appraisal, My Appraisals, My Buybacks and the Help page. Someone also named a viewer of a programme sees its contracts, Statistics and Analytics. |
| `buyback-manager.settings` | For whoever runs a programme: someone named its manager changes its settings, pricing rules, locations, public page and Discord webhooks, and sees its contracts and figures. Nothing on a programme they are not named on. |
| `buyback-manager.admin` | Everything, for every programme: adding and deleting programmes, naming their managers and viewers, global webhooks and the Diagnostic page. SeAT's superusers have it already. |

An admin names each programme's managers and viewers in Settings > Programme Access, as SeAT accounts or whole SeAT roles. Having a character in a corporation grants nothing, so a member can run a buyback under an alt corporation without reaching the main corporation's. A programme with nobody named is run and seen by admins alone.

Selling needs no account: the public page works without one, and a contract is matched whoever made it. Inside SeAT every Buyback Manager page needs one of the three permissions, so an account with none does not see the menu. The Appraise buttons in HR Manager and Structure Manager open the same Appraisal page and need `view` too.

---

## Manager Core integration (optional)

When [Manager Core](https://github.com/MattFalahe/manager-core) 1.2.0 or later is installed, Buyback Manager detects it automatically and adds the features below. An older Manager Core is left alone as if it were not installed, and Help, Settings and Diagnostics say it needs updating.

- **A price provider** for any market added in Manager Core, citadels included. For items it has not priced yet, the quote asks Manager Core to fetch them and waits up to 20 seconds for them. What has not arrived by then is priced by the fallback provider for that quote, and Manager Core keeps it priced from then on. A Manager Core price over 8 hours old goes to the fallback too, and is kept only when the fallback has none.
- **A provider per corporation**: each corporation picks what Manager Core prices its market through, the market's own provider or MCPraisal, Fuzzwork, Janice or Goonpraisal where Manager Core can price that market with it. Corporations on the same market can price through different providers.
- **Pricing preferences** in Manager Core, where an admin can override Buyback Manager's market, and its provider, centrally for every corporation. The Settings page says when an override is in force.
- **Events** for other plugins: `buyback.contract.matched / flagged / unmatched / completed / cancelled / expired / nudge`. [HR Manager](https://github.com/MattFalahe/HR-Manager) listens for `completed` and credits each buyback to the seller's contribution.
- **Seen by Manager Core**: from Manager Core 1.2.1, Buyback Manager tells it which build is running, so Manager Core's Diagnostics lists it and its Watchdog says so if Buyback Manager stops loading. With an older Manager Core nothing is sent.

Install or uninstall Manager Core in any order. There is no composer dependency between them.

---

## Scheduled job

| Command | Cadence | Purpose |
|---|---|---|
| `buyback-manager:sync-contracts` | every 15 minutes | Detect contracts, resolve appraisal keys, raise review flags, notify, nudge idle contracts, and prune old data. |

It registers automatically. The Diagnostic page's Health Checks tab confirms it is present, and its Sync Now button runs a detection pass on demand. To run one from the command line instead, `--sync` runs it straight away rather than queueing it:

```bash
docker exec -it seat-docker-front-1 php artisan buyback-manager:sync-contracts --sync
```

### Moving off a development build

Builds before 1.0.0 kept their data in `buyback_*` tables, which stay next to 1.0.0's until you clear them. Point `SEAT_PLUGINS` at `mattfalahe/buyback-manager`, with no branch after it, restart SeAT, then run this once. It carries your programme over or starts fresh, then removes what the old build left. `--carry-over` or `--fresh` picks without asking, and `--force` skips the confirmation. Run without `-it`, it asks nothing, so give it both. The [CHANGELOG](CHANGELOG.md) has the full steps.

```bash
docker exec -it seat-docker-front-1 php artisan buyback-manager:upgrade-dev-build
```

---

## Known limitations

- Player-target detection requires the designated character's token to carry `read_character_contracts`.
- The appraisal key must be pasted into the contract Description; a contract without one is not tracked by design.
- Janice prices at the five trade hubs only. Fuzzwork prices at those hubs or any region, and Manager Core at any market added there.
- An item with no orders on the side its rule pays on is not accepted. At a hub other than Jita, Jita's price can fill that side.
- A citadel SeAT does not know about cannot be resolved to a system, so a contract there is flagged when location rules are set.
- SeAT keeps a corporation's structure owners current only while one of its directors has a token. For other corporations it has the owner a character's lookup first recorded and never checks again, and a structure whose owner it cannot tell does not match an owner's entry.

---

## Tests

The tests need no SeAT and no MySQL, and run on every push on PHP 8.1 to 8.4. The price chain runs against an in-memory SQLite database built by the plugin's own migrations. To run them yourself, from a checkout:

```bash
composer install --working-dir=tests
tests/vendor/bin/phpunit
```

They cover the price chain (provider, fallback, cache and the Pricing problems alert), each provider's answer, the paste reader, the pricing rules, refined value, the thin-market guard, haul fees and the volumes they are charged on, the contract sync against SeAT's contract tables, who counts as a member and what member rates pay, the scope Open in game adds to SeAT's list and whether SeAT asks for it, webhook delivery and retries, who a webhook pings as the seller, a member's own buybacks, what Test Connection reports, the upkeep of Manager Core subscriptions, the public page's link lookup and key status, and what Help says each other plugin adds, and read the source for what would otherwise only show on a live install: Blade directives closed the way Blade reads them, routes and views that exist, migrations named as they should be and running in order on an empty database, the docs keeping up with the commands, and nothing writing to SeAT's tables.

---

## Support

- **Email:** mattfalahe@gmail.com
- **SeAT Discord:** https://discord.gg/azquy29nqs
- **GitHub:** https://github.com/MattFalahe/Buyback-Manager
- **Support my work:** I'm an EVE Online Partner. If you buy something in the [EVE Online store](https://store.eveonline.com/), enter my creator code `MATTFALAHE` at checkout. It costs you nothing extra and supports my plugins.

---

## License

GPL-2.0-or-later. Author: Matt Falahe.

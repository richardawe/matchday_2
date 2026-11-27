# Agent API and the agent role

The social media assistant ("Matchday agent") has its own login with the **agent** role and a
long-lived API token. It can read the site's content data, request video renders, mark social posts
as posted, write **draft** articles, post **breaking news** (live at once) and upload **videos** for posting
(public for 7 days). It cannot open billing, payments, users, secrets or settings,
and it cannot delete anything. Every API request, and every change it makes in the admin, is written
to the audit log on `/admin/agent`.

## 1. Create the agent login and token

Run the migrations first (every deploy does this).

**From the admin (no shell needed):** log in as an admin, open **Admin → Content → Agent access**
(`/admin/agent`):

1. Fill in *Name* (`Matchday agent`), *Email* and a *Password* (12+ characters), then **Save agent login**.
2. Click **Issue new token**. The token (`mda_…`) is shown **once**. Copy it into the assistant's
   secure setting. Only a SHA-256 hash is stored, so it can't be shown again; issue a new one if it's lost
   (older tokens are revoked by default).
3. Revoke a token there at any time.

**From a private terminal (cPanel Terminal or SSH, never a CI log):**

```bash
cd ~/matchday-africa
php artisan agent:create agent@example.com                      # random password + token, each printed once
php artisan agent:create agent@example.com --password='…'       # set the password yourself
php artisan agent:create agent@example.com --no-token           # update the login only
```

Running it again for the same email issues a fresh token and revokes the old one. An email that
already belongs to an admin or a member is refused: the agent always has its own account.

The agent logs in at `https://matchday.africa/login` with that email and password and lands on the
**Content studio** (`/admin/studio`).

### What the agent can open in the admin

| Page | Allowed |
|---|---|
| Content studio `/admin/studio` | view, Render story, edit hook/banter/captions |
| Social queue `/admin/social-queue` | view, Mark posted (not Undo) |
| Articles `/admin/blogs` | list, view, preview, create and edit **drafts** (anything it saves is a draft; published articles are closed) |
| Slideshows, Matches, Match previews | view only |
| Breaking news `/admin/breaking` | closed: the agent posts, edits and ends its items through the API (`/api/agent/breaking`) |
| Everything else (dashboard, signups, users, commerce, payments, YouTube, secrets, uploads, sync, cache, any delete) | **403** |

The list lives in `App\Http\Middleware\AdminMiddleware::AGENT_ROUTES`; `tests/Feature/AgentAccessTest`
walks every admin route and checks the rest answer 403.

## 2. Using the API

Base URL `https://matchday.africa/api/agent`. Send the token as a bearer token. Responses are JSON.

```bash
export MD_TOKEN='mda_…'   # from the assistant's secure setting, never from a file in the repo
curl -s https://matchday.africa/api/agent/matches?status=ft -H "Authorization: Bearer $MD_TOKEN"
```

* **Limits:** 120 requests a minute per token (`AGENT_API_PER_MINUTE`); writes (`POST`) 20 a minute
  (`AGENT_API_WRITES_PER_MINUTE`). Over the limit: `429` with `Retry-After`.
* **Errors:** `401` bad, missing or revoked token; `403` an article the agent did not create; `404` unknown id; `422` invalid input (with `errors`);
  `503` the feature is switched off or not migrated (the message says which).
* **Times:** ISO 8601 UTC (`…Z`). `from`/`to` are UTC dates (`YYYY-MM-DD`).
* **Links** carry no UTM tags except captions in the social queue (`utm_campaign=story`, etc.).

### GET /matches

`status=live|ft|upcoming`, `from`, `to`, `competition` (short code `PL`, ESPN slug `eng.1`, name or id), `limit` (max 100, default 30).
Finished and live matches newest first; upcoming soonest first.

```bash
curl -s "https://matchday.africa/api/agent/matches?status=ft&from=2026-11-15&to=2026-11-16&competition=PL" \
  -H "Authorization: Bearer $MD_TOKEN"
```

Each match: `id, home, away, competition, competition_code, kickoff_utc, status, home_score, away_score, url,
minute, half_time, venue, referee, attendance, events[] {type: goal|red_card, minute, extra_minute, side, player,
assist, own_goal, penalty}, stats {possession, shots, …: {home, away}}, lineups (API-Football or ESPN, as stored),
standings[] (the competition's current table), stories[] {id, lang, status, mp4_url}`.

### GET /players

`q` (name search: every word must appear, so `salah`, `mohamed salah` and `M. Salah` all find Mohamed Salah),
`country` (FIFA code such as `NGA` or a name; includes confirmed heritage), `club` (team id or part of the name),
`african=true` (only players we cover: an African nationality or a confirmed, sourced heritage record), `limit`.

```bash
curl -s "https://matchday.africa/api/agent/players?african=true&club=Fulham" -H "Authorization: Bearer $MD_TOKEN"
curl -s "https://matchday.africa/api/agent/players?q=ouazane" -H "Authorization: Bearer $MD_TOKEN"
```

Each player: `nationality, nationality_code, in_african_scope, african_label` ("Nigeria", "of Ghanaian descent"),
`heritage[] {country, kind, status, source_url}`, `season {goals, assists, league}` (Premier League only, from
match events), `photo {url, credit, licence, licence_url, source_url, artist}` (licence-checked Wikimedia Commons
photos only; null when there is none; always show the credit), `page_url`.

### POST /players/{id}/photo and POST /player-photos (give a player a photo)

When a story or slideshow shows flags because a player has no photo, find a free photo of them on Wikimedia
Commons and attach it. The site checks it exactly as its own lookups do: the file must be on Commons (a
`commons.wikimedia.org/wiki/File:…` page or an `upload.wikimedia.org/wikipedia/commons/…` image), a JPEG or PNG,
at least 700 px wide, under CC0, public domain, CC BY or CC BY-SA. Anything else is refused with 422 and the
reason (non-Commons URL, NC/ND or unknown licence, too small). English Wikipedia uploads are refused: many are
fair-use.

```bash
# A player we have a row for (find the id with GET /players?q=): 201 {player_id, name, photo}
curl -s -X POST "https://matchday.africa/api/agent/players/6850/photo" -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" -d '{"source_url":"https://commons.wikimedia.org/wiki/File:Alex_Iwobi_2023.jpg"}'
# A player with no row (a national-team scorer): stored in the name library the stories also read
curl -s -X POST "https://matchday.africa/api/agent/player-photos" -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" -d '{"name":"Abdellah Ouazane","source_url":"https://commons.wikimedia.org/wiki/File:…"}'
```

`photo` is `{url, credit, licence, licence_url, source_url, artist, title, library}`; `url` is the original on
upload.wikimedia.org, the site keeps its own cropped copy. Commons unreachable or rate-limiting: 503, try later.
A new photo is used from the next render: re-render the story with `POST /render` to see it.

### GET /radio

`latest=true` for the newest published edition, else `limit` (max 30).

```bash
curl -s "https://matchday.africa/api/agent/radio?latest=true" -H "Authorization: Bearer $MD_TOKEN"
```

Each edition: `audio_url` (static mp3), `video_url` (when the radio video exists), `transcript` (the full script),
`running_order[] {position, text, start, end, stories[] {headline, source, url, rumour}}`, `disclosure`
(the AI/voice line that must go with any post).

### GET /radio/{id}, POST /radio/{id}/retry, POST /radio (making editions)

```bash
# Any edition's state, queued and failed ones included: status, stage, attempts, failure_reason
curl -s https://matchday.africa/api/agent/radio/87 -H "Authorization: Bearer $MD_TOKEN"
# Re-queue a FAILED edition (as Server operations radio-retry): 202, then poll status_url
curl -s -X POST https://matchday.africa/api/agent/radio/87/retry -H "Authorization: Bearer $MD_TOKEN"
# A fresh edition outside the 06:00/12:00/18:00 WAT slots, from the facts available now: 202
curl -s -X POST https://matchday.africa/api/agent/radio -H "Authorization: Bearer $MD_TOKEN"
```

The server's minute worker (`radio:work`) writes the script, runs the script checks and the fact review, voices it and,
with auto-publish on, publishes it; poll `GET /radio/{id}` until `status` is `published` or `failed` (a few minutes).
Every check still applies: a script that repeats a story or adds a detail the facts don't support fails, and
`failure_reason` says why. Rules: one edition in the queue at a time (`409` with the busy edition), at most
`RADIO_AGENT_EXTRA_PER_DAY` (4) extra editions a Lagos day (`429`), only `failed` editions are retried, and not
once they are six hours old (`409`: start a fresh one instead). `503` while radio is off.

### GET /articles

`status=draft|published|archived`, `limit`. Drafts included. `url` is set for published articles only.

### POST /articles and PATCH /articles/{id} (write, picture and edit the agent's own articles)

```bash
curl -s -X POST https://matchday.africa/api/agent/articles -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"title":"Iwobi rescues Fulham","content":"<p>…</p><img src=\"https://matchday.africa/media/blog/agent-1f3c….webp\" alt=\"Iwobi\">",
       "excerpt":"…","featured_image":"https://matchday.africa/media/blog/agent-9a2e….jpg","category":"Football News",
       "match_id":123,"sources":["https://…"],"publish":true}'
curl -s -X PATCH https://matchday.africa/api/agent/articles/42 -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"title":"…","content":"…","excerpt":"…","featured_image":"https://matchday.africa/media/blog/agent-….png","category":"Transfers"}'
```

A draft unless `"publish": true` (then live at once, `url` set). Returns `201` / `200` with the article, which now
also carries `category` and `featured_image` (its public URL, or null).

| Field | Rules |
|---|---|
| `title` | Required on `POST`, at most 255 characters |
| `content` (or `body`) | Required on `POST`. HTML or Markdown, as articles already are. Pictures in it (`<img src>`, `srcset`, Markdown `![alt](url)`) must be on our own site: a URL from `POST /images`, or another `.jpg`/`.jpeg`/`.png`/`.webp` path on matchday.africa. Anything else: `422` naming the URLs |
| `excerpt` (or `summary`) | Optional, at most 500 characters |
| `featured_image` | Optional: a URL from `POST /images` (it must exist), or another picture on matchday.africa (`https://matchday.africa/matches/12/card.png`, or the path `/matches/12/card.png`). Other sites: `422`. `null` on `PATCH` removes it |
| `category` | Optional: one of the categories articles already use (any letter case; stored in the existing spelling). Unknown: `422` listing the valid ones. `null` on `PATCH` removes it |
| `match_id`, `sources` | `POST` only, as before |
| `publish` | Optional boolean, see below |

`PATCH` works on articles **this agent account created** only, drafts and published ones alike; an article a person
or another agent account wrote answers `403`. It changes only the fields sent from the list above; anything else
(author, status or dates, slug) is ignored. A published article keeps its slug (its address) and publish date when
its title changes; a draft's slug follows its new title. Every edit that changes something updates `updated_at` and
writes an `edit` row to `article_publish_logs` (shown on `/admin/settings`); the request itself is in the audit log.
(In the admin, `/admin/blogs` still saves the agent's work as drafts.)

### POST /images (upload a picture for articles)

```bash
curl -s -X POST https://matchday.africa/api/agent/images -H "Authorization: Bearer $MD_TOKEN" \
  -F "file=@iwobi.jpg;type=image/jpeg"
# → 201 {"id":"agent-9a2e…","url":"https://matchday.africa/media/blog/agent-9a2e….jpg","content_type":"image/jpeg",
#        "bytes":184233,"width":1600,"height":900,"uploaded_by":7,"created_at":"2026-11-27T12:30:00Z"}
```

| Field | Rules |
|---|---|
| `file` | Required, multipart. A JPEG, PNG or WebP picture, at most 10 MB and 40 megapixels |

* **Checks:** the type is read from the file's bytes (magic bytes, the image header and fileinfo must agree), not from
  the name or the `Content-Type` header. A script or page renamed `.jpg`, a picture with markup or script inside it,
  GIF and SVG answer `422`.
* **Storage:** kept for good with the editor's article pictures (`storage/app/public/blog-images/`), served at
  `/media/blog/agent-{random}.{jpg|png|webp}`. The name is random; the uploaded file name is never used. Not touched by
  the 7-day MP4 clean-up. Anyone with the link can open it, so upload only pictures we may publish (our own renders,
  licensed Commons files with the credit in the article).
* **Errors:** `422` wrong type, over 10 MB or 40 megapixels; `413` when the server's PHP upload limit is lower than the file.
* Counts as a write (20 a minute per token) and is in the audit log.

### POST /articles/{id}/publish and POST /articles/{id}/unpublish

```bash
curl -s -X POST https://matchday.africa/api/agent/articles/42/publish -H "Authorization: Bearer $MD_TOKEN"
curl -s -X POST https://matchday.africa/api/agent/articles/42/unpublish -H "Authorization: Bearer $MD_TOKEN"
```

Publish goes live exactly as the editor's Publish button on `/admin/blogs` does (`App\Services\Articles\ArticlePublisher`):
status `published`, `published_at` now, a unique slug, the sitemap and the front page's article fragments ("New on
Matchday", hero, Latest News) cleared. Unpublish puts it back to `draft`. `200` with the article (`published_by: "agent"`
while live); `404` unknown id; `403` for an article a person wrote, and `403` while publishing is switched off.

Rules for every publish or unpublish (these endpoints, `"publish"` on `POST`/`PATCH /articles`):
- only articles the agent created;
- the switch `AGENT_CAN_PUBLISH` (`.env`, default `true`) or an admin at `/admin/settings` (which wins) can turn it off;
  while off, publishing answers `403` and a `POST /articles` with `"publish": true` saves nothing;
- each one writes a row to `article_publish_logs` (article id, action, agent or editor, time); `/admin/blogs` shows
  "Published by agent" with the time, `/admin/settings` the recent rows.

### POST /slideshows/{id}/approve

Puts a ready slideshow live (its page, the reels feed, the social queue and YouTube), as an editor's approval does.
`409` until it is rendered.

### POST /media (upload a video for posting)

Uploads an MP4 the assistant made or edited (for example a cut-down of a story render) and returns a public
HTTPS link that social platforms can fetch.

```bash
curl -s -X POST https://matchday.africa/api/agent/media -H "Authorization: Bearer $MD_TOKEN" \
  -F "file=@story-45-tiktok.mp4;type=video/mp4" -F "render_id=story:45"
# → 201 {"id":"3f0c…","url":"https://matchday.africa/generated/agent/3f0c….mp4","content_type":"video/mp4",
#        "bytes":8123456,"render_id":"story:45","created_at":"2026-11-18T12:30:00Z","expires_at":"2026-11-25T12:30:00Z"}
```

| Field | Rules |
|---|---|
| `file` | Required, multipart. An MP4 (`video/mp4`; the file itself must be an MP4 container), at most 200 MB |
| `render_id` | Optional: the render it was made from, `story:<id>` or `slideshow:<id>` (must exist). Stored with the upload and in the audit log |

* **Serving:** the file is a static file at `/generated/agent/{uuid}.mp4`, served by the web server itself with
  `Content-Type: video/mp4` and byte ranges (`Accept-Ranges`, `206 Partial Content`), like the story and reel videos,
  so TikTok, Instagram, YouTube, Buffer and iPhones can fetch and seek it. The name is a random UUID; anyone with the
  link can download it, so upload only what is meant to be posted.
* **Lifetime:** kept for **7 days**, then deleted (`agent:media-prune`, hourly). Post or schedule it within the week;
  after that the URL answers 404.
* **Errors:** `422` not an MP4, over 200 MB or an unknown `render_id`; `413` when the server's own PHP upload limit
  (`upload_max_filesize` / `post_max_size`) is lower than the file: the message names the limit. The admin page
  **Social media uploads** (`/admin/social-media`) shows the server's limits; raise them in cPanel (MultiPHP INI Editor)
  to 200M or more for the full 200 MB.
* Counts as a write (20 a minute per token). Every upload is in the audit log with its `render_id`.

### Breaking news: POST /breaking, PATCH /breaking/{id}, POST /breaking/{id}/end, GET /breaking

One short headline in a black and yellow **Breaking** banner at the top of the homepage, and as a slim strip at the
top of match pages and the Matchday Radio pages (`/listen`, `/listen/{id}`). Only one item shows at a time: the
newest one that has not ended or expired. The agent's items **go live at once** (no approval step); every request
is in the audit log, and each item shows on the admin dashboard and on **Admin → Content → Breaking news**
(`/admin/breaking`) with who posted it, where admins can edit or end it.

```bash
curl -s -X POST https://matchday.africa/api/agent/breaking -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"headline":"Osimhen signs a new deal to 2030","body":"The striker commits his future after talks this week.",
       "link_url":"https://matchday.africa/blogs/osimhen-new-deal",
       "image_url":"https://upload.wikimedia.org/wikipedia/commons/thumb/…/960px-….jpg",
       "image_credit":"Jane Doe / Wikimedia Commons / CC BY-SA 4.0","expires_in_hours":6}'
# → 201 {"id":7,"status":"live","headline":"…","link_kind":"article","expires_at":"2026-11-18T18:00:00Z","created_by":"Matchday agent",…}

curl -s -X PATCH https://matchday.africa/api/agent/breaking/7 -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" -d '{"headline":"Osimhen signs to 2030","expires_in_hours":2}'
curl -s -X POST https://matchday.africa/api/agent/breaking/7/end -H "Authorization: Bearer $MD_TOKEN"
curl -s https://matchday.africa/api/agent/breaking -H "Authorization: Bearer $MD_TOKEN"   # {"current": {…}|null, "items": [30 newest]}
```

| Field | Rules |
|---|---|
| `headline` | Required, at most 90 characters, sentence case. Emoji arrows and sirens are removed; banned phrasing ("quietly", "most people", "it's not X, it's Y", all-caps sentences) is refused with `422` |
| `body` | Optional, at most 280 characters (shown under the headline on the homepage only) |
| `link_url` | Optional `http(s)` link: an article (`/blogs/…`), a match page (`/matches/{id}`), a video (a reel, a story mp4, YouTube or TikTok) or the source story on another site. The button reads *Read more*, *Match centre*, *Watch*, *Listen* or *Source: bbc.co.uk*; links to other sites open in a new tab with `rel="noopener nofollow"` |
| `image_url` | Optional, `https` only; shown on the homepage banner. Only images we may use (a licensed Commons file, our own render): the site hotlinks it as given |
| `image_credit` | Required with `image_url`: author, source and licence, e.g. `Jane Doe / Wikimedia Commons / CC BY-SA 4.0`. Shown under the image as "Photo: …" |
| `expires_in_hours` | 1-48, default 6. On `PATCH` it resets the end time to that many hours from now |

Items end on their own at `expires_at`; `POST /breaking/{id}/end` takes one off at once (ending twice is harmless).
`PATCH` and `end` work on **the agent's own items** (`403` for an item an admin posted); an ended item cannot be
edited (`422`, post a new one). `GET` returns `current` (on the site now, or `null`) and the 30 newest `items` with
`status` `live|expired|ended`, `source` `agent|admin`, `created_by`, `updated_by`, `ended_by`. The site caches the
current item for up to 30 seconds. Before the migration the endpoints answer `503`.

### GET /predictions

`days` (1-60, default 14). Per match with calls: `entries {accounts, guests}`, `calls {home_win, draw, away_win, top_scores}`,
`result {score, exact, right_result, points_awarded}` after full time; and the last five Beat the Griot rounds
(`griot_points, players, beat_the_griot, winners_drawn, calls[]`). Counts only: no names, emails or phone numbers.

### GET /analytics

`days=1|7|30` (default 7, Lagos days).

```bash
curl -s "https://matchday.africa/api/agent/analytics?days=7" -H "Authorization: Bearer $MD_TOKEN"
```

`visits {total, by_source[], by_campaign[], by_source_campaign[], by_day[]}`: page loads that carry `utm_source`,
counted once per browser session per tag set (bots skipped). Counting starts with this release; sessions without
UTM tags and click maps stay in Microsoft Clarity. `signups {total, by_source[], by_campaign[]}` from first-touch
attribution on new accounts.

### POST /render and GET /render/{id}

```bash
# A 61-75 s match story (lang en or fr; hook and banter are optional editor lines)
curl -s -X POST https://matchday.africa/api/agent/render -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"type":"match_story","match_id":123,"hook":"Iwobi at the death","banter":"Arsenal fans, breathe","lang":"en"}'
# → 202 {"id":"story:45","status":"pending","status_url":"https://matchday.africa/api/agent/render/story:45"}

# A radio video for an episode (published Matchday Radio edition)
curl -s -X POST https://matchday.africa/api/agent/render -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" -d '{"type":"radio_video","episode_id":88}'

# A colour slideshow for a finished match (an editor approves slideshows before they are public)
curl -s -X POST https://matchday.africa/api/agent/render -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" -d '{"type":"slideshow","match_id":123}'

curl -s https://matchday.africa/api/agent/render/story:45 -H "Authorization: Bearer $MD_TOKEN"
```

Status: `pending → rendering → ready` (or `failed` with `error`; retried up to 3 times). When ready:
`mp4_url` (static, `200 video/mp4`, byte ranges), `cover_url` (JPG), `duration_seconds`, `hook`, `captions`
per channel, `photo_credit`, and `social_queue_id`. A match story takes one to two minutes to render once
it starts; renders start each minute. Requesting the same type, match and language again re-renders it
(the old video is replaced at the same URL when the new one is ready).

### GET /social-queue and POST /social-queue/{id}/posted

The same list as the posting bot's `/api/social-queue` (reels, previews, slideshows, radio, and the new
`story:<id>` items).

```bash
curl -s https://matchday.africa/api/agent/social-queue -H "Authorization: Bearer $MD_TOKEN"
curl -s -X POST https://matchday.africa/api/agent/social-queue/story:45/posted -H "Authorization: Bearer $MD_TOKEN" \
  -H "Content-Type: application/json" -d '{"channel":"tiktok","external_post_id":"7311…","url":"https://www.tiktok.com/@matchday_africa/video/7311…"}'
```

A `match_story` item:

```json
{
  "id": "story:45", "type": "match_story", "status": "ready", "lang": "en",
  "duration_seconds": 68.0, "hook": "Late drama! Alex Iwobi levels it in the 89th minute",
  "video_url": "https://matchday.africa/generated/stories/45/story.mp4",
  "cover_url": "https://matchday.africa/generated/stories/45/cover.jpg",
  "captions": {"tiktok": "…", "instagram": "…", "x": "… (≤280)", "youtube": "…"},
  "hashtags": "#MatchdayAfrica #AfricanFootball",
  "photo_credit": "Jane Doe / Wikimedia Commons / CC BY-SA 4.0",
  "landing_urls": {"tiktok": "https://matchday.africa/matches/123?utm_source=tiktok&utm_medium=social&utm_campaign=story&utm_content=match-123", "…": "…"},
  "match": {"id": 123, "home": "Arsenal", "away": "Fulham", "score": "2-2", "…": "…"},
  "channels": {"tiktok": {"posted": false, "…": "…"}, "…": "…"}
}
```

`radio_video` items carry the edition's AI/voice disclosure in their captions; post them as they are.

## 3. Match-story videos (how they are made)

* After full time (`story:render`, every minute; on in production because every deploy writes `STORY_VIDEOS=true`, unless the repository variable `STORY_VIDEOS` is `false`): finished matches in `STORY_COMPETITIONS`
  (default `PL,eng.1`) are queued `STORY_DELAY_MINUTES` (2) after the last update, and rendered up to
  `STORY_CONCURRENCY` (2) at a time. A Premier League Saturday's six 15:00 matches are ready within about
  five minutes of the whistle. If the score or goals change within 45 minutes, the story is drawn again once.
* Only verified data: the score, goals with minutes and assists, red cards, the match's stats columns, the
  current table, earlier results between the clubs, each club's form and next fixture, and the featured
  African (or confirmed African-descent) player's numbers. Missing facts are left out, never estimated.
* 1080x1920, 30 fps, H.264 + AAC, 61-75 s (cuts of 3-5 s; quiet matches are padded with verified recaps,
  busy ones lose optional cuts). Black and #FFD23F with each club's colours, Ken Burns zooms, kinetic text,
  score counter. Text stays inside the TikTok safe zone (top 150 px, bottom 380 px, right 140 px clear):
  a render fails rather than break it.
* Photos: only the licence-checked Wikimedia Commons library (credit stored and shown). No crests, broadcast
  footage or agency photos. The opening card features the winning (or last) scorer, then the top scorer, then the
  best-rated African player, then anyone named in the match events; when the first choice has no photo, the
  site looks them up on Commons (Wikidata image, else a Commons file named after them) and, if none is free,
  the next player on that list who has one leads instead (up to `STORY_PHOTO_CANDIDATES`, 8). Only when nobody
  has a photo does the card show the name and both flags. Every night at 02:40 London `players:commons-photos`
  fills missing photos for players at clubs playing in the next three days.
* Music: only `matchday_original_beat_v1.mp3`, looked for in `resources/audio/`, `storage/app/music/`
  or `STORY_MUSIC_PATH`. Until it is there, stories render silent and the studio says so.
  Check with `php artisan story:render --check`.
* French: `lang=fr` puts the on-screen text and captions in French.

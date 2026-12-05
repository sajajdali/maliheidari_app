# Realtime chat (Laravel Reverb + Echo)

Client ↔ panel chat broadcasts `chat.message.sent` on private channel `chat.{conversationId}`.
SPAs subscribe with Laravel Echo; HTTP polling remains as fallback (6s when WS down, 30s when live).

## Code (this PR)

| Piece | Role |
|---|---|
| `backend/config/broadcasting.php` | Reverb connection |
| `backend/routes/channels.php` | Authorize client owner / staff with `chat.reply` |
| `POST /broadcasting/auth` | Sanctum Bearer auth (`auth:client,staff`) |
| `@heidari/api` Echo helper | Shared Reverb client + auth |
| `ChatView.vue` / `ChatCenterView.vue` | Subscribe + poll fallback |

## Local

1. `BROADCAST_CONNECTION=reverb` in `backend/.env`
2. Run Reverb: `php artisan reverb:start --host=0.0.0.0 --port=8080` (or docker-compose `reverb` service)
3. Frontend Vite proxies `/broadcasting` → API and `/app` → Reverb `:8080`
4. Optional local Vite env:

```env
VITE_REVERB_APP_KEY=heidari-local-key
VITE_REVERB_HOST=127.0.0.1
VITE_REVERB_PORT=8080
VITE_REVERB_SCHEME=http
```

## Production — needs Sajjad approval (do not install without OK)

No new system packages are required if PHP 8.3 + existing `laravel/reverb` composer dep are already deployed.
These **process / nginx / env** steps need explicit approval before running on `45.129.39.202`:

### 1) `backend/.env` (config only)

```env
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=heidari
REVERB_APP_KEY=<same-as-vite-key>
REVERB_APP_SECRET=<long-secret>
REVERB_HOST=api.maliheidari.ir
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
```

Then: `/www/server/php/83/bin/php artisan config:cache`

Ensure `CORS_ALLOWED_ORIGINS` includes `https://maliheidari.ir` and `https://panel.maliheidari.ir`.

### 2) Nginx WSS proxy on **api.maliheidari.ir** (aaPanel / site nginx)

Add inside the HTTPS server block (path matches Echo/Reverb `/app/{key}`):

```nginx
location /app {
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_pass http://127.0.0.1:8080;
    proxy_read_timeout 60s;
    proxy_send_timeout 60s;
}
```

Reload nginx only after Sajjad approves: `nginx -t && nginx -s reload` (or aaPanel reload for that site).

### 3) Keep Reverb running (supervisor / systemd)

Example supervisor program (path/user may differ on aaPanel):

```ini
[program:maliheidari-reverb]
command=/www/server/php/83/bin/php /www/wwwroot2/maliheidari_app/backend/artisan reverb:start --host=0.0.0.0 --port=8080
directory=/www/wwwroot2/maliheidari_app/backend
autostart=true
autorestart=true
user=www
redirect_stderr=true
stdout_logfile=/www/wwwroot2/maliheidari_app/backend/storage/logs/reverb.log
```

Then: `supervisorctl reread && supervisorctl update && supervisorctl start maliheidari-reverb`

### 4) Frontend build

`deploy.sh` already exports `VITE_REVERB_*` (defaults to `api.maliheidari.ir:443` / key from `.env`). After env + nginx + reverb are live, redeploy/build so SPA bundles include the key.

### Smoke check

1. Browser Network: WS to `wss://api.maliheidari.ir/app/...` → 101
2. `POST https://api.maliheidari.ir/broadcasting/auth` with Bearer → 200 for `private-chat.{id}`
3. Send message from client → panel thread updates without waiting for poll

Until steps 1–3 are approved and live, chat still works via **6s HTTP poll**.

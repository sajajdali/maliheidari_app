# Production deploy — maliheidari_app

## Scope (shared host)

| Item | Value |
|---|---|
| GitHub | `git@github.com:sajajdali/maliheidari_app.git` (`main`) |
| Server path | `/www/wwwroot2/maliheidari_app` **only** |
| Auto-deploy | GitHub push webhook → `backend/public/deploy-webhook.php` → `deploy.sh` |

Do **not** change `/www/wwwroot`, other vhosts, or existing `maliheidari.ir` / `maliheidari.com` (those still point at `tenant_core`).

## 1) Server clone (already done if agent ran it)

```bash
ssh -i ~/.ssh/shemiranweb -p 50214 root@45.129.39.202
cd /www/wwwroot2/maliheidari_app
# empty dir → clone into current path
git clone git@github.com:sajajdali/maliheidari_app.git .
# if SSH deploy key not set on server, HTTPS works (public repo):
# git clone https://github.com/sajajdali/maliheidari_app.git .
chmod +x deploy.sh
```

## 2) Create production `.env` (manual — no secrets invented)

```bash
cd /www/wwwroot2/maliheidari_app/backend
cp .env.example .env
# edit .env: APP_KEY, DB_*, OPENAI_*, SHSMS_*, PAYMENT_*, CLIENT_APP_URL, PANEL_APP_URL, CORS, REVERB_*, APP_URL, APP_DEBUG=false, APP_ENV=production
/www/server/php/83/bin/php artisan key:generate
```

Then first deploy:

```bash
cd /www/wwwroot2/maliheidari_app
./deploy.sh
```

## 3) aaPanel site steps (you must do)

Create **new** site(s) pointing at this app — do not repoint existing live domains until ready:

1. **API / Laravel**  
   - Root: `/www/wwwroot2/maliheidari_app/backend/public`  
   - PHP: **8.3** (aaPanel PHP-FPM 83)  
   - SSL as needed  

2. **Client SPA** (optional separate subdomain)  
   - Root: `/www/wwwroot2/maliheidari_app/frontend/apps/client/dist`  
   - Static / nginx; SPA fallback to `index.html`  

3. **Panel SPA** (optional separate subdomain)  
   - Root: `/www/wwwroot2/maliheidari_app/frontend/apps/panel/dist`  
   - Static / nginx; SPA fallback to `index.html`  

Proxy `/client/v1`, `/panel/v1`, `/media` from SPA hosts to the API host if you use separate domains (same pattern as local Vite proxies).

`deploy.sh` restarts **only** `php-fpm-83` — never MySQL or nginx globally.

## Realtime chat (Reverb)

See [realtime-chat-reverb.md](./realtime-chat-reverb.md) for Echo wiring and the **Sajjad-approval** server steps (Reverb process + nginx `/app` WSS proxy + `REVERB_*` / `VITE_REVERB_*`). Until those are live, chat keeps working via HTTP poll fallback.

## 4) Auto-update on push (webhook)

On server:

```bash
cd /www/wwwroot2/maliheidari_app
cp .deploy.env.example .deploy.env
# put a long random value (openssl rand -hex 32) — keep it only on the server
chmod 600 .deploy.env

# Optional (legacy): allow www to sudo deploy.sh. Preferred path is trigger+cron
# because aaPanel PHP often disables exec/shell_exec/proc_open.
cat >/etc/sudoers.d/maliheidari_app_deploy <<'EOF'
www ALL=(root) NOPASSWD: /www/wwwroot2/maliheidari_app/deploy.sh
EOF
chmod 440 /etc/sudoers.d/maliheidari_app_deploy
visudo -cf /etc/sudoers.d/maliheidari_app_deploy

# Required: root cron consumes deploy.trigger written by deploy-webhook.php
chmod +x /www/wwwroot2/maliheidari_app/deploy-cron.sh
(crontab -l 2>/dev/null | grep -v maliheidari_app/deploy-cron.sh; echo '* * * * * /www/wwwroot2/maliheidari_app/deploy-cron.sh') | crontab -

# API site open_basedir must include project root (Laravel + webhook):
# open_basedir=/www/wwwroot2/maliheidari_app/:/tmp/
```

GitHub → repo **Settings → Webhooks → Add webhook**:

- Payload URL: `https://api.maliheidari.ir/deploy-webhook.php`
- Content type: `application/json`
- Secret: same as `DEPLOY_WEBHOOK_SECRET` in `.deploy.env`
- Events: **Just the push event**
- Active: yes

Push to `main` → HMAC check → `deploy.trigger` → root cron → `./deploy.sh` (ff-only pull, composer --no-dev, pnpm build, migrate --force, caches, php-fpm-83 restart).

Logs: `/www/wwwroot2/maliheidari_app/deploy.log`

### Fallback: cron poll (if webhook not ready)

```cron
*/5 * * * * cd /www/wwwroot2/maliheidari_app && git fetch origin main && [ "$(git rev-parse HEAD)" != "$(git rev-parse origin/main)" ] && ./deploy.sh >> deploy.log 2>&1
```

## 5) Local push workflow

```bash
cd /Applications/XAMPP/xamppfiles/htdocs/github/maliheidari
git add -A && git commit -m "..." && git push origin main
```

No `vite dev` on production — builds only via `pnpm run build` inside `deploy.sh`.

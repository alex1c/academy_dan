# Manuals (Phase 2.1)

Russian end-user documentation for the Academy Dan schedule portal.

| File | Audience |
|------|----------|
| `USER_GUIDE_RU.md` | Students / teachers (public view) |
| `DISPATCHER_GUIDE_RU.md` | Schedule dispatchers |
| `ADMIN_GUIDE_RU.md` | Portal administrators |
| `QUICK_START_RU.md` | One–two page dispatcher print memo |
| `images/` | Real Playwright screenshots |
| `export/` | Generated PDF + DOCX (+ HTML intermediates) |

Plugin runtime copies (Help / admin «Инструкция») live under  
`plugins/academy-dan-schedule/docs/`. **Keep them in sync** when editing manuals.

## Refresh screenshots

Requires local portal at `http://localhost:3030` and demo dispatcher credentials via env (do not put passwords in Git).

```bash
cd docs/manuals
npm install playwright@1.49.1
npx playwright install chromium
set ADS_DEMO_USER=dispatcher_demo
set ADS_DEMO_PASS=***your-local-demo-password***
node capture-screenshots.mjs
```

Read-only against the owner week — no schedule mutations.

## Rebuild PDF / DOCX

```bash
node export-guides.mjs
python export-docx.py   # needs: pip install python-docx
```

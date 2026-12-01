# systemd timers for Academy Dan backups

Install **only** these units. Do not modify timers belonging to other projects.

```bash
sudo mkdir -p /var/backups/academy_dan
sudo chmod 700 /var/backups/academy_dan

sudo cp /opt/academy_dan/deploy/systemd/academy-dan-backup-*.service \
        /opt/academy_dan/deploy/systemd/academy-dan-backup-*.timer \
        /etc/systemd/system/

sudo systemctl daemon-reload
sudo systemctl enable --now academy-dan-backup-db.timer
sudo systemctl enable --now academy-dan-backup-files.timer
sudo systemctl enable --now academy-dan-backup-full.timer

systemctl list-timers 'academy-dan-backup-*'
journalctl -u academy-dan-backup-db.service -n 50
```

Manual pre-upgrade backup (before WP/plugin updates):

```bash
/opt/academy_dan/scripts/pre-upgrade-backup.sh
```

Rationale for systemd over cron: native Persistent= timers, journald logs, unit hardening (`ProtectSystem`, `ReadWritePaths` limited to Academy Dan paths).

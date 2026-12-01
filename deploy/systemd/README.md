# systemd timers for Academy Dan backups

Install **only** these units. Do not modify timers belonging to other projects.

```bash
sudo mkdir -p /var/backups/academy_dan /etc/academy_dan
sudo chmod 700 /var/backups/academy_dan
sudo chmod 750 /etc/academy_dan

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

## Hardening notes (P2-04)

- `ProtectHome=read-only` (not `true`) so optional `/root/.config/rclone` remains readable.
- Prefer `RCLONE_CONFIG=/etc/academy_dan/rclone.conf` with `ReadOnlyPaths=-/etc/academy_dan`.
- `ReadWritePaths` limited to `/var/backups/academy_dan` and `/opt/academy_dan`.
- Scripts must be `100755` in Git so `ExecStart=/opt/academy_dan/scripts/…` works after checkout.

Manual pre-upgrade backup:

```bash
/opt/academy_dan/scripts/pre-upgrade-backup.sh
```

Offsite stays disabled until configured; transfer failures fail the unit (non-zero exit).

# Ansible: server and database configuration

Deploys the telemedicine stack (nginx, OpenEMR + Jitsi module, Jitsi Meet,
MariaDB) from this repository onto Ubuntu servers, such as the AWS EC2
instances created by Terraform.

## Playbooks

| Playbook | Hosts | What it does |
|---|---|---|
| `site.yml` | all | Runs the three below in order |
| `common.yml` | app, db | Base packages, time zone, automatic security updates, SSH hardening (keys only), ufw firewall, swap, kernel UDP buffers for Jitsi |
| `database.yml` | db / app | `db_mode: server`: installs and hardens MariaDB, sets utf8mb4, creates the admin account for the app hosts and opens 3306 to them only. `server`/`rds`: checks the app host can log in to the database |
| `app.yml` | app | Installs Docker, checks out the repo, writes `.env` + a production Compose override + nginx config, gets Let's Encrypt certificates, starts the stack, waits for the OpenEMR installer and `emr-init`, checks both sites answer, and schedules nightly backups (optionally to S3) |
| `seed-demo.yml` | app | Creates the demo patient and a Video Visit appointment (same as `scripts/seed-demo.php`) |

Roles: `common`, `docker`, `mariadb`, `db_check`, `telemedicine`, `backup`.

## Database modes

Set `db_mode` in `inventories/production/group_vars/all/main.yml`:

| `db_mode` | Database | Needs |
|---|---|---|
| `container` (default) | MariaDB container on the app host, as in local dev | nothing |
| `server` | Dedicated MariaDB server | a host in the `db` group |
| `rds` | Amazon RDS (MariaDB/MySQL) | `rds_endpoint`, `rds_master_user`, and `rds_master_password` in a vault |

For `server` and `rds`, the MariaDB container is disabled and OpenEMR's installer
creates the `openemr` database and user on the external server using the admin
account.

## Requirements

- A Linux or WSL controller with Ansible 2.16+ (Ansible does not run on Windows
  directly). In WSL: `sudo apt install pipx && pipx install --include-deps ansible`.
- Ubuntu 22.04/24.04 servers reachable over SSH with a key, a sudo user
  (`ubuntu` on EC2).
- DNS A records for `emr_host` and `meet_host` pointing at the app host (needed
  for Let's Encrypt).
- Open in the AWS security group: 22/tcp, 80/tcp, 443/tcp, 10000/udp (and 3306
  from the app host to the db host / RDS).
- RAM: 8 GB recommended on the app host (4 GB + swap works).

## Usage

```bash
cd ansible
# If the repo is on a Windows drive (/mnt/d/...), Ansible ignores ansible.cfg in
# a world-writable folder; point it there explicitly:
export ANSIBLE_CONFIG=$PWD/ansible.cfg

ansible-galaxy collection install -r requirements.yml
# 1. Edit inventories/production/hosts.yml (server IPs)
# 2. Edit inventories/production/group_vars/all/main.yml
#    (emr_host, meet_host, letsencrypt_email, db_mode, backup_s3_bucket)
ansible all -m ping
ansible-playbook site.yml
```

Re-run `app.yml` to deploy a new version (set `app_version` to a branch, tag or
commit). Everything is idempotent.

## Secrets

Passwords and the JWT secret are generated on the first run and saved on the
controller in `ansible/credentials/<env>/` (git-ignored). **Back that folder up**:
the database and Jitsi data depend on these values, and the OpenEMR admin
password is in `credentials/production/openemr_admin_password`.

To pin a secret, or for the RDS master password, create an encrypted vault:

```bash
cp inventories/production/group_vars/all/vault.yml.example inventories/production/group_vars/all/vault.yml
ansible-vault encrypt inventories/production/group_vars/all/vault.yml
ansible-playbook site.yml --ask-vault-pass
```

## Backups

`/usr/local/sbin/telemedicine-backup` runs nightly (02:15 by default) and
writes a dump of the `openemr` database and an archive of the OpenEMR `sites`
volume to `/var/backups/telemedicine/<timestamp>/`, keeping 7 days. With
`backup_s3_bucket` set, each backup is also copied to S3 using the EC2 instance
profile (the role needs `s3:PutObject` on the bucket).

## Monitoring

With `monitoring_enabled` (the default), `app.yml` also starts
`monitoring/docker-compose.yml` (Prometheus, cAdvisor, Grafana) on the app
host. Its ports bind to 127.0.0.1 only; reach Grafana through an SSH tunnel:

```bash
ssh -i ~/.ssh/telemedicine.pem -L 3000:127.0.0.1:3000 ubuntu@<app host>
# then open http://localhost:3000 (user admin,
# password in credentials/<env>/grafana_admin_password)
```

Use `-L 9090:127.0.0.1:9090` for Prometheus. On the server the role overrides
two cAdvisor settings: it drops the host port (JVB already uses 8080), and it
uses `monitoring_cadvisor_image` (v0.55.1). Docker 29 stores images with the
containerd snapshotter, and older cAdvisor releases can't see any containers
there.

## Notes

- The server checks out only the `vendor/docker-jitsi-meet` submodule; the
  OpenEMR source isn't needed because the stack uses the official image.
- Generated files on the server: `/opt/telemedicine/.env`,
  `/opt/telemedicine/docker-compose.prod.yml` and
  `/opt/telemedicine/deploy/nginx/default.conf`. Run Compose there with both files:
  `docker compose -f docker-compose.yml -f docker-compose.prod.yml ps`.
- With `tls_enabled: false` everything runs over plain http, which is only
  useful for testing: browsers block the camera and microphone on non-localhost
  http pages.

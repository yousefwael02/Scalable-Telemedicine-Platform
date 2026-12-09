# Scalable-Telemedicine-Platform
Telemedicine platform for video consultations, appointment scheduling, and patient record management

> 📎 Project Name : Scalable Telemedicine Platform  
> 📌 Project Overview: Telemedicine apps require reliable and scalable deployment, even during high user load.  
> 👥 Team Members:
1. Huda Hussam
2. Nancy Ehab
3. Omar Rabeh
4. Yousef Ashraf
5. Yousef Wael
> 📎🎓 Instructor: Abu Bakr Yousri  
> 🎯 Project Objectives:  Build a telemedicine platform for video consultations, appointment scheduling, and patient record management  
> 📦 Project Scope :
1. Video consultation service (Dockerized)
2. Backend API and database services
3. Web dashboard for doctors/patients
4. CI/CD pipeline (Jenkins)
5. Kubernetes deployment for scalability
6. Prometheus dashboards for service and container metrics
7. Nginx for API and dashboard access
8. Terraform scripts for AWS EC2, RDS, S3
9. Ansible playbooks for server and database configuration
10 .Git repository for code and scripts
> 📅 Project Plan (5 Weeks)

---

## Architecture

The platform combines two open-source projects, pinned as git submodules under `vendor/`:

| Component | Upstream | Role |
|---|---|---|
| **OpenEMR** 8.5.0 | [openemr/openemr](https://github.com/openemr/openemr) (`vendor/openemr`, tag `v8_5_0`) | Patient records, appointment scheduling, clinician dashboard, patient portal |
| **Jitsi Meet** stable-11509-1 | [jitsi/docker-jitsi-meet](https://github.com/jitsi/docker-jitsi-meet) (`vendor/docker-jitsi-meet`) | Dockerized video consultations (web, prosody, jicofo, jvb) |

They are joined by our own OpenEMR module, [`services/openemr/oe-module-jitsi-telehealth`](services/openemr/oe-module-jitsi-telehealth):

- Adds a **Video Visit** appointment category.
- Clinician side: the appointment dialog in the OpenEMR calendar shows **Start video visit** for video-visit appointments.
- Patient side: the patient portal's appointment card shows **Join video visit**.
- Both buttons open the appointment's Jitsi room with a **JWT signed by OpenEMR**. Jitsi runs with `AUTH_TYPE=jwt` and guests disabled, so nobody can join without a token, and each token only works for its own appointment's room and only from 30 min before the start until 60 min after the end.

```
                 http://emr.localhost:8088          http://meet.localhost:8088
                            │                                 │
                     ┌──────┴─────────── nginx ───────────────┴──────┐
                     ▼                                               ▼
   ┌──────────────────────────────┐                ┌──────────────────────────────┐
   │ OpenEMR + jitsi module       │  signed JWT    │ jitsi web ─ prosody ─ jicofo │
   │ (records, calendar, portal)  │ ─────────────▶ │            │                 │
   └──────────────┬───────────────┘  (in the URL)  │           jvb ◀── UDP 10000 ─┼── browsers' media
                  ▼                                └──────────────────────────────┘
               MariaDB
```

The OpenEMR image (`services/openemr/Dockerfile`) is the official `openemr/openemr:8.5.0` image with the module copied in. The `vendor/openemr` source checkout is the matching release, kept for reading the code and extension points the module depends on.

## Running locally

Requirements: Docker Desktop (8 GB RAM for Docker is enough), Git Bash for the scripts.

```bash
git clone --recurse-submodules <this repo>   # or: git submodule update --init --depth 1
bash scripts/init-env.sh                     # writes .env with random secrets
docker compose up -d --build                 # first start: OpenEMR installs itself (~5-10 min)
docker compose logs -f emr-init              # wait for "emr-init: done"
```

| URL | What |
|---|---|
| http://emr.localhost:8088 | OpenEMR. Log in as `admin`; the password is `OPENEMR_ADMIN_PASSWORD` in `.env` |
| http://emr.localhost:8088/portal | Patient portal |
| http://meet.localhost:8088 | Jitsi Meet (rooms only open with a token from OpenEMR) |

### Try a video visit with demo data

```bash
echo "DEMO_PORTAL_PASSWORD=$(openssl rand -hex 10)" >> .env      # once
docker compose exec -T -e DEMO_PORTAL_PASSWORD="$(grep ^DEMO_PORTAL_PASSWORD= .env | cut -d= -f2)" openemr php < scripts/seed-demo.php
```

This creates the patient *Demo Patient* (portal user `demo-patient`, email `demo.patient@example.com`) and a *Video Visit* appointment with `admin` starting now.

1. **Clinician:** in OpenEMR open *Calendar*, click the appointment, then **Start video visit**.
2. **Patient:** in a second browser profile, log in at `/portal` with `demo-patient`, the password and the email; on *Appointments* click **Join video visit**.

To schedule your own: create an appointment with category **Video Visit** in the calendar.

## Running on Kubernetes

The same platform runs on Kubernetes (Docker Desktop's kind cluster), with self-healing and autoscaling: OpenEMR grows from 1 to 4 copies under load and shrinks back when it is quiet.

```bash
bash k8s/deploy.sh        # then open http://emr.localhost and http://meet.localhost
```

Architecture, step-by-step deployment, the video-visit and autoscaling demos, and troubleshooting are in **[`k8s/README.md`](k8s/README.md)**.

### Configuration

| Variable (`.env`) | Used by | Purpose |
|---|---|---|
| `JWT_APP_ID`, `JWT_APP_SECRET` | OpenEMR module + Jitsi prosody | Shared token issuer and HS256 secret |
| `PUBLIC_HTTP_PORT`, `EMR_HOST`, `MEET_HOST` | nginx, module | Public entry point |
| `JVB_ADVERTISE_IPS` | jvb | Set to the host's reachable IP when joining from other devices |

| `BOSH_RELATIVE`, `ENABLE_XMPP_WEBSOCKET` | jitsi web | Jitsi always builds `https://`/`wss://` signalling URLs from `PUBLIC_URL`; over plain http they must be `true` / `0`. With TLS in front (production), use `false` / `1` |

The module also reads `JITSI_JOIN_WINDOW_BEFORE_MINUTES` / `JITSI_JOIN_WINDOW_AFTER_MINUTES` (defaults 30 / 60) on the `openemr` container.

### Repository layout

```
docker-compose.yml               full local stack (includes vendor/docker-jitsi-meet/docker-compose.yml)
.env.example                     all settings; scripts/init-env.sh turns it into .env
services/openemr/                OpenEMR image, Jitsi module, post-install SQL job
services/nginx/                  reverse proxy for emr.* and meet.*
scripts/                         env generation, demo data
ansible/                         server + database configuration and deployment (see ansible/README.md)
k8s/                             Kubernetes manifests, deploy and load-test scripts (see k8s/README.md)
vendor/openemr                   OpenEMR source (submodule, v8_5_0)
vendor/docker-jitsi-meet         Jitsi Meet Docker setup (submodule, stable-11509-1)
```

### Verified locally

- Clinician appointment dialog renders **Start video visit**; patient portal renders **Join video visit** for the same room.
- Both signed links join the same Jitsi room.
- Joining without a token asks for a login (rejected); a valid token on a different room is refused.
- Not tested: real camera/microphone media, and connecting from a second device (set `JVB_ADVERTISE_IPS`).

Next steps from the project scope (not done yet): Jenkins pipeline, Prometheus dashboards and Terraform (EC2, RDS, S3). Server deployment with Ansible is in [`ansible/`](ansible/README.md); Kubernetes deployment is in [`k8s/`](k8s/README.md).

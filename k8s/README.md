# Kubernetes deployment

This folder runs the whole telemedicine platform (OpenEMR, MariaDB and Jitsi Meet) on
Kubernetes, with **self-healing** (crashed parts restart by themselves) and
**autoscaling** (the clinic website adds copies of itself under heavy load and removes
them when it is quiet).

It is the Kubernetes version of the root [`docker-compose.yml`](../docker-compose.yml):
same images, same settings, same `.env` file.

- [Quick start](#quick-start-one-command)
- [Architecture](#architecture)
- [What each file does](#what-each-file-does)
- [Step-by-step deployment](#step-by-step-deployment)
- [Demo: a video visit](#demo-a-video-visit)
- [Demo: autoscaling](#demo-autoscaling)
- [Useful commands](#useful-commands)
- [Troubleshooting](#troubleshooting)
- [Tested](#tested)
- [Clean up](#clean-up)

---

## Requirements

| What | Notes |
|---|---|
| **Docker Desktop** with Kubernetes on | Settings → **General** → tick **Use containerd for pulling and storing images**, then Settings → **Kubernetes** → **Create cluster** → **kind**, 1 node |
| **Git Bash** | All commands below are bash. In VS Code: Terminal → ⌄ next to **+** → Git Bash |
| **Memory** | Give Docker at least 8 GB (Docker Desktop → Settings → Resources) |

Check the cluster is up:

```bash
kubectl get nodes          # one node, STATUS Ready
```

---

## Quick start (one command)

From the project folder:

```bash
bash k8s/deploy.sh
```

The script downloads the images, builds the OpenEMR image, installs the cluster
add-ons, deploys everything and waits until it is ready. The first run takes about
5–15 minutes, because OpenEMR installs itself into the database. It is safe to run again.

When it finishes:

| URL | What | Login |
|---|---|---|
| http://emr.localhost | OpenEMR: records, calendar (doctors) | `admin` / `grep OPENEMR_ADMIN_PASSWORD .env` |
| http://emr.localhost/portal | Patient portal | created by the demo below |
| http://meet.localhost | Jitsi Meet video | rooms open only with a link from OpenEMR |

---

## Architecture

```
                         Browser
              ┌────────────┴─────────────┐
   http://emr.localhost         http://meet.localhost          video (UDP 10000)
              │                          │                            │
   ┌──────────┴──────────────────────────┴───────────┐                │
   │        Ingress  (ingress-nginx controller)      │                │
   └──────────┬──────────────────────────┬───────────┘                │
              ▼                          ▼                            ▼
   ┌─────────────────────┐   ┌───────────────────────────────────────────────┐
   │ openemr  ×1..4 (HPA)│   │ jitsi-web ×1..3 (HPA) ─ prosody ─ jicofo ─ jvb │
   │  + Jitsi module     │   └───────────────────────────────────────────────┘
   └─────────┬───────────┘     prosody checks the JWT ticket made by OpenEMR
             ▼
   ┌─────────────────────┐   ┌─────────────────────┐
   │ mysql (MariaDB)     │◀──│ emr-init (Job, once)│ registers module + "Video Visit"
   └─────────────────────┘   └─────────────────────┘

   namespace: telemedicine     passwords: Secret "app-env" (made from .env)
```

| Kubernetes object | Used for | Compose equivalent |
|---|---|---|
| **Namespace** | One "folder" for the whole project | project name |
| **Secret** `app-env` | Passwords and settings from `.env` | `.env` |
| **Deployment** | Keeps N copies of a pod running, restarts crashed ones | service + `restart:` |
| **Service** | A fixed name for a group of pods (`mysql`, `openemr`, `prosody`...) | service name |
| **PersistentVolumeClaim** | Disks that survive pod restarts (database, OpenEMR `sites/`) | volume |
| **Job** + **ConfigMap** | One-time setup script (`emr-init`) | `emr-init` service |
| **Ingress** | Routes `emr.localhost` and `meet.localhost` | `nginx` container |
| **LoadBalancer Service** | Opens UDP 10000 for video (Ingress only carries HTTP) | `ports: 10000/udp` |
| **HorizontalPodAutoscaler** | Adds or removes copies based on CPU | *(not possible in Compose)* |

---

## What each file does

Files are numbered in the order they are applied. Every file has comments
explaining each setting.

| File | Contents |
|---|---|
| [`00-namespace.yaml`](00-namespace.yaml) | The `telemedicine` namespace |
| [`10-mariadb.yaml`](10-mariadb.yaml) | Database: disk (PVC), Deployment, Service `mysql` |
| [`20-openemr.yaml`](20-openemr.yaml) | OpenEMR: disk, Deployment (with an initContainer, see below), Service |
| [`30-emr-init.yaml`](30-emr-init.yaml) | Job that registers the Jitsi module and the *Video Visit* category |
| [`40-ingress.yaml`](40-ingress.yaml) | Web addresses, plus sticky sessions for multiple OpenEMR copies |
| [`50-jitsi.yaml`](50-jitsi.yaml) | Jitsi: prosody, web, jicofo, jvb, plus the UDP video Service |
| [`60-autoscaling.yaml`](60-autoscaling.yaml) | Autoscalers for `openemr` (1–4) and `jitsi-web` (1–3) |
| [`deploy.sh`](deploy.sh) | Runs every step below in one go |
| [`load-test.sh`](load-test.sh) | Generates traffic for the autoscaling demo |

### Design decisions

- **OpenEMR initContainer.** The OpenEMR image ships starter files in its `sites/` folder.
  Docker Compose copies them into a new volume automatically, but Kubernetes does not:
  an empty disk hides them and OpenEMR crashes. A small initContainer copies them onto
  the disk the first time.
- **Video does not go through the Ingress.** Media is UDP; an Ingress only carries HTTP.
  `jvb` has its own `LoadBalancer` Service on UDP 10000, and `JVB_ADVERTISE_IPS=127.0.0.1`
  tells browsers on this PC where to send video.
- **Sticky sessions.** Each OpenEMR copy keeps its own login sessions, so the Ingress
  sends each browser back to the same copy using a cookie.
- **No `replicas:` in the autoscaled Deployments** (`openemr`, `jitsi-web`). The
  autoscaler decides how many copies run. A fixed `replicas: 1` in the file would
  reset it to 1 copy every time the files are re-applied, even under heavy load.
- **One node, one disk.** All OpenEMR copies share the `openemr-sites` disk. That
  works here because the cluster has one node; on a multi-node cluster the disk
  must be shared storage (`ReadWriteMany`, e.g. AWS EFS).
- **What is not autoscaled:** MariaDB (a database can't simply be copied), prosody and
  jicofo (Jitsi runs one of each), and jvb (each copy needs its own UDP address).
- **Images are pre-downloaded with Docker.** The kind cluster shares Docker Desktop's
  images, and `docker pull` is more reliable on slow networks than the cluster's own
  download.

---

## Step-by-step deployment

This is what `deploy.sh` does. Use it to understand the platform or to show it one
part at a time.

### 1. Passwords and namespace

```bash
bash scripts/init-env.sh                     # creates .env with random passwords (once)
kubectl apply -f k8s/00-namespace.yaml
kubectl -n telemedicine create secret generic app-env --from-env-file=.env
```

### 2. Images

```bash
docker build -t telemedicine/openemr:8.5.0-jitsi services/openemr
for img in mariadb:11.4 busybox:latest ghcr.io/jitsi/{prosody,web,jicofo,jvb}:stable-11509-1; do docker pull "$img"; done
```

### 3. Cluster add-ons

```bash
# Ingress controller: receives the web traffic
kubectl apply -f https://raw.githubusercontent.com/kubernetes/ingress-nginx/controller-v1.12.1/deploy/static/provider/cloud/deploy.yaml

# metrics-server: measures CPU, needed by the autoscaler
kubectl apply -f https://github.com/kubernetes-sigs/metrics-server/releases/latest/download/components.yaml
kubectl -n kube-system patch deployment metrics-server --type=json -p='[{"op":"add","path":"/spec/template/spec/containers/0/args/-","value":"--kubelet-insecure-tls"}]'
```

### 4. Database

```bash
kubectl apply -f k8s/10-mariadb.yaml
kubectl -n telemedicine get pods -w          # wait for mysql 1/1 Running, then Ctrl+C
```

### 5. OpenEMR

```bash
kubectl apply -f k8s/20-openemr.yaml
kubectl -n telemedicine logs -f deploy/openemr   # first start installs OpenEMR (~2-10 min)
```

### 6. Setup job

```bash
kubectl -n telemedicine create configmap emr-init-scripts --from-file=services/openemr/init
kubectl apply -f k8s/30-emr-init.yaml
kubectl -n telemedicine logs -f job/emr-init     # ends with "emr-init: done"
```

### 7. Jitsi, web addresses and autoscaling

```bash
kubectl apply -f k8s/50-jitsi.yaml -f k8s/40-ingress.yaml -f k8s/60-autoscaling.yaml
kubectl -n telemedicine get pods                 # everything 1/1 Running, emr-init Completed
```

Open http://emr.localhost and log in as `admin`.

---

## Demo: a video visit

1. **Create a demo patient and a Video Visit appointment starting now:**

   ```bash
   grep -q ^DEMO_PORTAL_PASSWORD= .env || echo "DEMO_PORTAL_PASSWORD=$(openssl rand -hex 10)" >> .env
   kubectl -n telemedicine exec -i deploy/openemr -- env DEMO_PORTAL_PASSWORD="$(grep ^DEMO_PORTAL_PASSWORD= .env | cut -d= -f2)" php < scripts/seed-demo.php
   ```

2. **Doctor** (normal browser window): http://emr.localhost → `admin` → **Calendar** →
   click the appointment → **Start video visit**.
3. **Patient** (private window): http://emr.localhost/portal → user `demo-patient`,
   password from `grep DEMO_PORTAL_PASSWORD .env`, email `demo.patient@example.com` →
   **Appointments** → **Join video visit**.

Both are now in the same call. Opening http://meet.localhost directly does not open a
room: only the signed link from OpenEMR does.

---

## Demo: autoscaling

**Terminal 1**, watch the autoscaler:

```bash
kubectl -n telemedicine get hpa openemr -w
```

**Terminal 2**, send heavy traffic:

```bash
bash k8s/load-test.sh
```

What you see in terminal 1:

| Time | TARGETS | REPLICAS | Meaning |
|---|---|---|---|
| start | `cpu: 3%/60%` | 1 | Quiet: one copy is enough |
| ~30 s | `cpu: 200%+/60%` | 1 → **4** | Overloaded: the autoscaler adds copies |
| after Ctrl+C in terminal 2 | `cpu: 2%/60%` | 4 → **1** | Quiet again: extra copies removed after ~1 min |

`kubectl -n telemedicine get pods -l app=openemr` shows the extra copies starting
(`0/1`) and becoming ready (`1/1`).

**Self-healing demo:** delete a pod and watch the Deployment replace it:

```bash
kubectl -n telemedicine delete pod -l app=mysql
kubectl -n telemedicine get pods -w
```

---

## Useful commands

| Command | Shows |
|---|---|
| `kubectl -n telemedicine get pods` | Every pod and its status |
| `kubectl -n telemedicine get all,pvc,ingress,hpa` | Everything in the project |
| `kubectl -n telemedicine logs deploy/openemr` | A component's output (`-f` to follow) |
| `kubectl -n telemedicine describe pod <name>` | Details; the **Events** at the bottom explain most errors |
| `kubectl top pods -n telemedicine` | CPU and memory per pod |
| `kubectl -n telemedicine port-forward svc/openemr 8080:80` | Temporary tunnel to a Service (http://localhost:8080) |

---

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `ImagePullBackOff` / `ErrImagePull`, Events say `short read` or `unexpected EOF` | The cluster's download was cut off | `docker pull <image>`, then `kubectl -n telemedicine delete pod <pod>` |
| `docker build` fails with `no such host` | Network/DNS hiccup | Run it again; if it keeps failing, restart Docker Desktop or turn off the VPN |
| OpenEMR `CrashLoopBackOff`, logs say `Cannot upgrade - OpenEMR is not configured yet` | The disk is empty and the starter files are missing | Already fixed by the initContainer in `20-openemr.yaml`; re-apply that file |
| HPA shows `cpu: <unknown>/60%` | metrics-server is still starting, or the `--kubelet-insecure-tls` patch is missing | Wait one minute; check `kubectl top pods -n telemedicine` |
| http://meet.localhost gives 404 | The Ingress doesn't have the `meet.localhost` rule | `kubectl apply -f k8s/40-ingress.yaml` |
| `kubectl` says `connection refused` | Kubernetes is not running | Start it in Docker Desktop and check `kubectl get nodes` |
| A pod is `Pending` | Not enough memory for Docker | Docker Desktop → Settings → Resources: give Docker at least 8 GB |

---

## Tested

On Docker Desktop with a 1-node kind cluster (Kubernetes 1.36):

- Every manifest passes `kubectl apply --dry-run=server`.
- All pods reach `Running` (`emr-init` reaches `Completed`); `deploy.sh` re-run on a
  running cluster finishes with everything ready.
- OpenEMR installs itself, the login page works at http://emr.localhost, and the Jitsi
  module and *Video Visit* category are registered.
- Jitsi: prosody, jicofo and jvb connect to each other (jicofo logs
  `Added new videobridge`); http://meet.localhost answers.
- Demo patient and appointment are created with `seed-demo.php`.
- Autoscaling: under `load-test.sh` OpenEMR went from 1 to 4 copies (CPU 249% of
  target) and back to 1 after the load stopped. Self-healing: deleted pods are replaced.

Not tested yet: a full video call with camera and microphone through the UDP
LoadBalancer, and `deploy.sh` on a brand-new empty cluster.

## Clean up

```bash
kubectl delete namespace telemedicine        # removes the platform and its data
```

Your `.env` file and the images stay. `bash k8s/deploy.sh` brings everything back.

## Next steps

- **Helm chart:** package these files with separate settings for local and AWS.
- **Production on AWS (EKS):** an RDS database (from Terraform) instead of the MariaDB
  pod, shared storage (EFS) for OpenEMR, and HTTPS with cert-manager.
- **Jenkins:** build the OpenEMR image, push it to a registry and deploy on every merge.

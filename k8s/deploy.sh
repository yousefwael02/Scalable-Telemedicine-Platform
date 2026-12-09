#!/usr/bin/env bash
# Deploys the whole telemedicine platform to the current Kubernetes cluster
# (made for Docker Desktop's kind cluster). Safe to run again: every step
# only changes what is missing or different.
#
#   bash k8s/deploy.sh
set -euo pipefail
cd "$(dirname "$0")/.."

NS=telemedicine
JITSI_VERSION=stable-11509-1
OPENEMR_IMAGE=telemedicine/openemr:8.5.0-jitsi
INGRESS_NGINX_URL=https://raw.githubusercontent.com/kubernetes/ingress-nginx/controller-v1.12.1/deploy/static/provider/cloud/deploy.yaml
METRICS_SERVER_URL=https://github.com/kubernetes-sigs/metrics-server/releases/latest/download/components.yaml

step() { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }

step "0/6 Checking the cluster"
kubectl get nodes
if [[ ! -f .env ]]; then
  bash scripts/init-env.sh
fi

# Docker Desktop downloads images more reliably than the cluster itself, and
# the kind cluster shares Docker's images, so download them with Docker first.
step "1/6 Downloading images with Docker"
for img in mariadb:11.4 busybox:latest \
           ghcr.io/jitsi/prosody:$JITSI_VERSION ghcr.io/jitsi/web:$JITSI_VERSION \
           ghcr.io/jitsi/jicofo:$JITSI_VERSION ghcr.io/jitsi/jvb:$JITSI_VERSION; do
  echo "  $img"
  docker pull -q "$img" >/dev/null
done

step "2/6 Building the OpenEMR image (OpenEMR + Jitsi module)"
docker build -q -t "$OPENEMR_IMAGE" services/openemr >/dev/null
echo "  $OPENEMR_IMAGE"

step "3/6 Installing cluster add-ons (ingress-nginx, metrics-server)"
kubectl apply -f "$INGRESS_NGINX_URL" >/dev/null
kubectl apply -f "$METRICS_SERVER_URL" >/dev/null
# Same reason as step 1: download the add-ons' images with Docker too.
addon_images=$( { kubectl -n ingress-nginx get deploy,job -o jsonpath='{..image}'; echo
                  kubectl -n kube-system get deploy metrics-server -o jsonpath='{..image}'; } \
                | tr ' ' '\n' | sort -u )
for img in $addon_images; do
  echo "  ${img%@*}"
  docker pull -q "$img" >/dev/null || echo "  (could not download it now; Kubernetes will retry)"
done
# kind's nodes use self-signed certificates: let metrics-server accept them.
if ! kubectl -n kube-system get deploy metrics-server -o jsonpath='{.spec.template.spec.containers[0].args}' | grep -q kubelet-insecure-tls; then
  kubectl -n kube-system patch deployment metrics-server --type=json \
    -p='[{"op":"add","path":"/spec/template/spec/containers/0/args/-","value":"--kubelet-insecure-tls"}]'
fi
kubectl -n ingress-nginx rollout status deploy/ingress-nginx-controller --timeout=5m

step "4/6 Namespace, Secret (from .env) and ConfigMap (init scripts)"
kubectl apply -f k8s/00-namespace.yaml
# "create --dry-run | apply" = create it, or update it if it already exists
kubectl -n $NS create secret generic app-env --from-env-file=.env \
  --dry-run=client -o yaml | kubectl apply -f -
kubectl -n $NS create configmap emr-init-scripts --from-file=services/openemr/init \
  --dry-run=client -o yaml | kubectl apply -f -

step "5/6 Deploying the platform (every file in k8s/)"
kubectl apply -f k8s/

step "6/6 Waiting until everything is ready (the first run installs OpenEMR: 2-10 min)"
for d in mysql openemr prosody jitsi-web jicofo jvb; do
  kubectl -n $NS rollout status deploy/$d --timeout=15m
done
kubectl -n $NS wait --for=condition=complete job/emr-init --timeout=15m

step "Done"
kubectl -n $NS get pods
cat <<'EOF'

  OpenEMR (doctors):   http://emr.localhost         user: admin
  Patient portal:      http://emr.localhost/portal
  Jitsi (video):       http://meet.localhost

  Admin password:      grep OPENEMR_ADMIN_PASSWORD .env
  Autoscaling demo:    bash k8s/load-test.sh
EOF

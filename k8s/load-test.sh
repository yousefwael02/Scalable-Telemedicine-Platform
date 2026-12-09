#!/usr/bin/env bash
# Autoscaling demo: sends non-stop requests to OpenEMR from inside the cluster.
# Watch the autoscaler in a second terminal:
#   kubectl -n telemedicine get hpa openemr -w
# Press Ctrl+C here to stop: the load pod is deleted and the load stops.
set -uo pipefail

NS=telemedicine
URL='http://openemr/interface/login/login.php?site=default'

stop_load() {
  echo
  echo "Stopping the load..."
  kubectl -n $NS delete pod load --ignore-not-found --wait=false >/dev/null
  exit 0
}
trap stop_load INT TERM

kubectl -n $NS delete pod load --ignore-not-found >/dev/null
kubectl -n $NS run load --image=busybox:latest --image-pull-policy=IfNotPresent --restart=Never -- \
  sh -c "while true; do wget -q -O /dev/null '$URL'; done" >/dev/null
kubectl -n $NS wait --for=condition=Ready pod/load --timeout=2m >/dev/null

echo "Sending load to OpenEMR. Press Ctrl+C to stop."
while true; do sleep 1; done

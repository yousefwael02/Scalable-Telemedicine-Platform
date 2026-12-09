#!/usr/bin/env bash
# Autoscaling demo: sends non-stop requests to OpenEMR from inside the cluster.
# Watch the autoscaler in a second terminal:
#   kubectl -n telemedicine get hpa openemr -w
# Press Ctrl+C here to stop; the load pod then deletes itself.
set -euo pipefail

kubectl -n telemedicine delete pod load --ignore-not-found >/dev/null
echo "Sending load to OpenEMR... (Ctrl+C to stop)"
kubectl -n telemedicine run load --rm -i --image=busybox:latest --image-pull-policy=IfNotPresent --restart=Never -- \
  sh -c "while true; do wget -q -O /dev/null 'http://openemr/interface/login/login.php?site=default'; done"

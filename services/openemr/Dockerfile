# OpenEMR with the Jitsi telehealth module baked in.
# The version must match the vendor/openemr submodule tag (v8_5_0) because the
# module's portal template overrides a core template of that release.
ARG OPENEMR_VERSION=8.5.0
FROM openemr/openemr:${OPENEMR_VERSION}

ARG MODULE_DIR=/var/www/localhost/htdocs/openemr/interface/modules/custom_modules/oe-module-jitsi-telehealth
COPY --chown=apache:root oe-module-jitsi-telehealth/ ${MODULE_DIR}/

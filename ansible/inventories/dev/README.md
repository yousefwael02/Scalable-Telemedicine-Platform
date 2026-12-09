
# Development Inventory

This inventory is for development deployments.

## Configuration

Set the development VM connection details in hosts.yml.

Configure the following in group_vars/all/main.yml:

- emr_host
- meet_host
- db_mode

The default database mode is container.

TLS and automated backups are disabled by default for development.

## Install requirements

From the ansible directory:

    ansible-galaxy collection install -r requirements.yml

## Check connectivity

    ansible all -i inventories/dev/hosts.yml -m ping

## Deploy

    ansible-playbook -i inventories/dev/hosts.yml site.yml

## Credentials

Generated credentials are stored in:

    credentials/development/

Keep this directory safe and never commit credentials or private keys.

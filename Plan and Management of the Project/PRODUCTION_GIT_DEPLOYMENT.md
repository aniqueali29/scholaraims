# ScholarAIMS Production Git Deployment

This pipeline publishes a clean deployment snapshot from the development branch to the protected `scholaraims-production` branch in the same private repository. It reuses `tools/build_release_package.php`; it does not maintain a second packaging implementation.

Normal pushes and pull requests run the `Validate source` workflow (PHP/JavaScript syntax plus production-package boundary checks). They do not deploy. Only a matching version tag or an explicitly dispatched `Publish production snapshot` workflow can update `scholaraims-production`.

## One-time GitHub setup

1. Create the `scholaraims-production` branch in the existing private repository.
2. Open **Settings > Actions > General > Workflow permissions** and select **Read and write permissions**.
3. Run **Publish production snapshot** once from GitHub Actions. The workflow builds the production ZIP, checks it for forbidden paths, extracts it, and replaces the `scholaraims-production` branch contents.

Future releases require only a matching version tag:

```powershell
git tag v4.4.0
git push origin v4.4.0
```

The tag must equal `v` plus `SA_VERSION`. Ordinary branch pushes never deploy production.

## One-time Hostinger setup

1. Connect the private `scholaraims` repository in hPanel using its deploy SSH key and select the `scholaraims-production` branch.
2. Deploy that branch initially into a new empty staging directory. Do not point the first deployment at the existing live `lms` directory.
3. Enable Auto Deployment and register the Hostinger webhook for the `scholaraims-production` branch.
4. Verify the staging application before switching the live path.

## Persistent production state

The following must remain server-owned and must never be copied from Git or deleted during deployment:

- `.env`
- `config/backup_recovery.key`
- `config/license.key`
- `config/addon_entitlements/`
- `install/install.lock`
- `uploads/`
- `registration-portal/uploads/`
- `storage/registration_uploads/`
- `storage/backups/`
- `storage/logs/`
- the production database

Store these paths in a server-side shared directory and link them into the deployed application. In particular, keeping `config/backup_recovery.key` outside the release checkout prevents future deployments from making existing encrypted backups unrestorable.

## Release sequence

1. Commit and push the approved source changes.
2. Run the required release audits.
3. Set a new, unreleased `SA_VERSION`.
4. Create and push the matching version tag.
5. GitHub publishes the clean snapshot to `scholaraims-production`.
6. Hostinger receives that branch push and deploys it.
7. Run database migrations and a production health check.

Never commit production credentials, recovery keys, license caches, uploads, logs, backups, or database dumps to any branch.

# Phase 48 — Database Backup, Restore & Disaster Recovery

## Scope
This phase adds a logical full-instance MySQL backup, integrity verification, guarded restore procedure and operational recovery policy for the existing Docker Compose MySQL service (`db`).

## Delivered scripts
- `scripts/backup-db.sh`: runs `mysqldump --all-databases` inside the Compose `db` container, with InnoDB consistent snapshot, routines, triggers, events and binary-safe output; compresses the dump, validates gzip, writes SHA-256 sidecar and prunes backups older than the configured retention.
- `scripts/verify-backup.sh <file.sql.gz>`: checks gzip structure and mandatory SHA-256 sidecar.
- `scripts/restore-db.sh <file.sql.gz>`: verifies first, then requires `ALIBOZAR_CONFIRM_RESTORE=YES` before piping the all-database dump into the Compose MySQL instance.

## Usage
```bash
# Create backup (default ./backups, retain 14 days)
bash scripts/backup-db.sh

# Choose protected backup directory / retention
ALIBOZAR_BACKUP_DIR=/secure/backup/path ALIBOZAR_BACKUP_RETENTION_DAYS=30 bash scripts/backup-db.sh

# Verify integrity
bash scripts/verify-backup.sh backups/alibozar-all-YYYYMMDDTHHMMSSZ.sql.gz

# Restore — destructive; only after backup, target and maintenance window are verified
ALIBOZAR_CONFIRM_RESTORE=YES bash scripts/restore-db.sh /secure/backup/path/alibozar-all-YYYYMMDDTHHMMSSZ.sql.gz
```

## Recovery policy (initial proposal; owner approval required)
- RPO target: 24 hours for database logical backups.
- RTO target: 4 hours to restore database and pass application smoke checks.
- Frequency: daily full logical backup; run before every schema migration or risky release.
- Retention: 14 days local by default; production should use encrypted off-host/object storage with access separation and immutability.
- Verification: every backup gets gzip integrity and SHA-256 validation. At least monthly, restore into an isolated staging instance and run row-count checks plus application smoke tests.
- Encryption: not implemented by these scripts. Production backup storage must be encrypted at rest and in transit, with keys managed outside the repository.
- Monitoring: not wired to an alerting service; schedule and monitor from a protected host scheduler/automation system.

## Safety limitations
1. This is a logical MySQL backup, not a physical hot backup or point-in-time recovery. Binary logs are not configured/archived by this phase.
2. The dump includes all databases in the Compose MySQL instance, including system schemas. Restore is destructive and target-specific.
3. Restore does not stop application writers, validate the target identity, or automatically run application-level smoke tests. Operator must stop writers and verify the intended target first.
4. Backups remain local unless `ALIBOZAR_BACKUP_DIR` points to a separately mounted protected location. No off-site upload is implemented.
5. No actual backup or restore was run because Docker CLI/runtime is unavailable in this environment. Only script syntax and safe local fixture checks were run.
6. Do not store production backups under Git or include actual database dumps in source ZIP archives.
7. Default RPO/RTO are proposed targets, not measured service guarantees.

## Operator runbook
1. Confirm maintenance window and free disk space.
2. Create a fresh backup and verify its checksum.
3. Copy it to encrypted off-host storage and verify the copy.
4. Stop application write traffic before restore.
5. Confirm the exact target MySQL instance and database inventory.
6. Restore only with explicit `ALIBOZAR_CONFIRM_RESTORE=YES`.
7. Validate schemas, migration ledgers, critical table counts and API smoke tests.
8. Record restore duration and data-loss window; update actual RPO/RTO.

# Absensi SDN Ciburayut 01 — GitHub Safe Source

This package is prepared for source-code version control.

Excluded from this package:
- production database dump
- teacher/student photos
- teacher signatures
- generated uploads/themes
- local backup PHP files
- production/sample spreadsheets and source documents

Before deployment, copy `config/database.php` values from the protected server configuration. Never commit production credentials, API tokens, student/teacher personal data, photos, or signatures.

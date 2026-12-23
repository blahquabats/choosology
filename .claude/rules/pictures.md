---
paths:
  - "ajax/{uploadresource,saveresource,deleteresource,listresources,pic}.php"
  - "lib/{resource,pic-list}-helpers.php"
  - "mystuff/resources.php"
  - "scripts/regenerate_thumbs.php"
---

# Pictures and uploads

**PHP GD is required for image uploads.** Without it, `ajax/uploadresource.php` refuses uploads (older builds fell back to copying the full image into `thumbs/`, which made UI icons enormous). If thumbs were already created without GD, rebuild them with `php scripts/regenerate_thumbs.php` (optional `--user=SomeName`).
- Uploaded pictures/resources are written to the filesystem under `storage/pics` (configured via `pics_root` in `connect.local.php`); this dir is git-ignored.

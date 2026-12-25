---
paths:
  - "ajax/{uploadresource,saveresource,deleteresource,listresources,pic}.php"
  - "lib/{resource,pic-list}-helpers.php"
  - "mystuff/{resources,account}.php"
  - "lite/account.php"
  - "scripts/regenerate_thumbs.php"
---

# Pictures and uploads

**PHP GD is required for image uploads.** Without it, `ajax/uploadresource.php` refuses uploads (older builds fell back to copying the full image into `thumbs/`, which made UI icons enormous). If thumbs were already created without GD, rebuild them with `php scripts/regenerate_thumbs.php` (optional `--user=SomeName`).
- Uploaded pictures/resources are written to the filesystem under `storage/pics` (configured via `pics_root` in `connect.local.php`); this dir is git-ignored.
- **One way to save an upload:** `choosology_picture_store()` (`lib/resource-helpers.php`), for Resources (1 MB, kept as sent) and the **profile image** (My Information and 3.1 My Account; up to 12 MB or the server's own limit). A profile image is redrawn at 1000 px at most, upright, without the camera's hidden data such as the location; a GIF within 1 MB stays as it is. Either way it joins the member's pictures. 3.1 uses it at once; Classic when the page is saved, like one from the library.
- Thumbnails follow a JPEG's EXIF orientation (`choosology_jpeg_orientation()`, read by hand: no `exif` extension needed).
- The dev servers start with `upload_max_filesize=12M`; PHP's own default is 2 MB. The hint on the page shows the limit in force.

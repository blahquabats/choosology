---
paths:
  - "ajax/{uploadresource,saveresource,deleteresource,listresources,pic}.php"
  - "lib/{resource,pic-list}-helpers.php"
  - "lib/{pictures,visitor-pictures}.php"
  - "mystuff/{resources,account}.php"
  - "lite/account.php"
  - "scripts/regenerate_thumbs.php"
---

# Pictures and uploads

**PHP GD is required for image uploads.** Without it, `ajax/uploadresource.php` refuses uploads (older builds fell back to copying the full image into `thumbs/`, which made UI icons enormous). If thumbs were already created without GD, rebuild them with `php scripts/regenerate_thumbs.php` (optional `--user=SomeName`).
- `lib/pictures.php` turns a picture's id into its address or a tag. `ajax/pic.php` sends the file itself, and lets go of the session first: otherwise the browser would get a page's pictures one at a time.
- Uploaded pictures/resources are written to the filesystem under `storage/pics` (configured via `pics_root` in `connect.local.php`); this dir is git-ignored.
- **One way to save an upload:** `choosology_picture_store()` (`lib/resource-helpers.php`), for Resources (1 MB, kept as sent) and the **profile image** (My Information and 3.1 My Account; up to 12 MB or the server's own limit). A profile image is redrawn at 1000 px at most, upright, without the camera's hidden data such as the location; a GIF within 1 MB stays as it is. Either way it joins the member's pictures. 3.1 uses it at once; Classic when the page is saved, like one from the library.
- **Pasted into a screen** (Classic's screen editor; `use=screen`): redrawn like a profile image, named "Pasted image" unless the file has a name of its own, in the category "Pasted". A large PNG with nothing see-through becomes a JPEG (browsers copy photos as PNG). 3.1's writing box can't add pictures.
- **A visitor's pasted pictures** (`lib/visitor-pictures.php`) wait in `universal/visitors` under the owner `&visitor`: `ajax/pic.php` shows them only to that visit, no list offers them, at most 20 a draft and 500 in all. Signing up with the draft moves the ones it uses to the new account under the same id; the rest go about two days after the visit's last page (tidied when anyone opens the trial editor).
- **Shared pictures** (owner `&everyone`) come from the `universal` folder only (`choosology_pic_path_is_shared()`). The list used to take in every member's folder; those old rows are no longer offered but still show where a story uses one.
- **Addresses:** stories store `ajax/pic.php?id=N`; `choosology_omit_unreachable_pic_images()` writes it in full when a screen is shown, because 3.1's pages are one folder down. Every place that shows a screen's text gives its pictures `max-width: 100% !important; height: auto !important`, so a size set by the author still shrinks in proportion.
- Thumbnails follow a JPEG's EXIF orientation (`choosology_jpeg_orientation()`, read by hand: no `exif` extension needed).
- The dev servers start with `upload_max_filesize=12M`; PHP's own default is 2 MB. The hint on the page shows the limit in force.

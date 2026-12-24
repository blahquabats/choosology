---
paths:
  - "authent.php"
  - "resetpass.php"
  - "author.php"
  - "ajax/{authentajax,signup,signupchallenge,passwordreset,saveaccount,removeaccount}.php"
  - "lib/{account,signin,signup,password,password-reset,visit}-helpers.php"
  - "lib/account-removal.php"
  - "lib/play-surface.php"
  - "mystuff/account.php"
  - "lite/{account,login,signup,forgot,author}.php"
---

# Accounts, signing in and profiles

- **Account settings:** Classic My Information (`mystuff/account.php`, JSON to `ajax/saveaccount.php`) and Lite **My Account** (`lite/account.php`, plain form post with a session token) both save through `choosology_account_save()` in `lib/account-helpers.php`; validation is the pure `choosology_account_validate_input()` (a missing key leaves that setting unchanged). Lite My Account carries account facts, profile image + bio, every setting, password change and account removal. Image uploads stay in Classic Resources.
- **Public profile** (Classic `author.php` at `#/author/<name>`, Lite `lite/author.php`): a lab ID badge from `choosology_author_badge_html()` (`lib/play-surface.php`, shared; Classic hangs it on a lanyard, Lite draws a bevelled 3.1 card) with role band (Researcher / Lab staff), photo, badge number from the account id (`choosology_author_badge_number()`), join date, stat boxes (experiments, plays, rating, Degrees) and a barcode generated from the name; Field notes (bio) and published experiments sit beside it.
- **Visitor strip (Classic header):** signed-out visitors see a slim strip like the signed-in one, "Visitor · Sign in · Apply for lab access". **Sign in** folds the login form (`#loginbox-inner.loginbox-drop`, same ids as before) down beneath it at the strip's width; Esc or a click elsewhere closes it, and `#/signin` (or any `a[href='#/signin']`, `window.choosologyOpenSignIn()`) opens it. Lite's sign-in page maps to `#/signin` both ways.
- Signup is available from the visitor strip via **Apply for lab access** (modal → `ajax/signupchallenge.php` + `ajax/signup.php`). Successful signup logs the user in immediately. The form labels **Email address** and puts the email policy plus the two email checkboxes (confirmation, Lab bulletin) in an inset right under it (`.signup-email-inset`; Lite `fieldset.lite-inset`). Welcome mail uses PHP `mail()` when available; otherwise `welcome_pending` stays set for a later send.
- **Forgot credentials?** in the sign-in panel opens a reset-request modal (`ajax/passwordreset.php` → email link → `resetpass.php`). Lite uses `lite/forgot.php` then the same `resetpass.php` landing page. Stored in `users.reset_token` / `reset_expires`. Responses stay generic so account existence is not leaked; when `mail()` fails and `CHOOSOLOGY_DEBUG=1`, the JSON/Lite form may include a `debug_url`. Classic wrong-password feedback shakes `#loginbox-inner` vertically (not `#topbox`) so the right-edge login chrome does not walk off-screen.
- **Passwords** (`lib/password-helpers.php`): new and changed passwords use `password_hash()` (`choosology_password_hash()`); check with `choosology_password_verify()`, never by comparing hashes in SQL. Old `md5("cYo" . password)` digests still verify and are rehashed at the owner's next sign-in. Passwords are 6 to 72 bytes (`CHOOSOLOGY_PASSWORD_MIN_BYTES` / `CHOOSOLOGY_PASSWORD_MAX_BYTES`), the same for sign-up, password change and reset links; check with `choosology_password_length_error()`.
- **Signing in** goes through `lib/signin-helpers.php` everywhere (Classic `ajax/authentajax.php`, Lite `lite/login.php`, the Remember-me cookie, signup): `choosology_signin_attempt()` checks the password and the failed-attempt limit (8 per typed name/email or 30 per address in 15 minutes, table `signin_failures`; Classic answers `3`, Lite shows the sentence), and `choosology_signin_start_session()` is the only place a session becomes signed in (session flags, visit, guide, daily check-in, Remember-me). Add sign-in side effects there, not in the callers.
- **Remember me** (`choosologyLogin` cookie, `authent.php`): two random 40-hex codes in `oven`, valid 30 days (`CHOOSOLOGY_REMEMBER_DAYS`); cookie values are format-checked before any query. Cookies are never touched by `connect.php`'s escaping, so escape them yourself.
- **Removing an account** (`choosology_account_remove()` in `lib/account-removal.php`, for Classic and Lite) saves everything in one step or changes nothing, then deletes the picture files. Experiments stay as empty rows (`avail = 'removed'`): title, notes, tags, screens, choices and publish-check quotes are erased. **A new column that holds something an author wrote must be erased there too.** Comments become "[deleted]" by "[deleted user]".

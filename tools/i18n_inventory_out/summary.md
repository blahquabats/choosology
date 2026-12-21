# Choosology user-facing text inventory

Areas marked (exempt) stay hard-coded by decision (see AGENTS.md, "User-facing text"). Date formats are not listed.

- Strings found: **720** (560 distinct), about **2,652** words
- Built from fragments (concatenated or interpolated): **85**
- In Lite pages: 55; Classic/shared: 656; email: 9

| Area | Strings | Distinct | Words | Fragments | Files |
| --- | ---: | ---: | ---: | ---: | ---: |
| office-dashboard | 88 | 87 | 274 | 8 | 2 |
| editor | 45 | 30 | 178 | 8 | 13 |
| browse-home-news | 31 | 24 | 96 | 9 | 11 |
| messages-comments | 27 | 23 | 71 | 4 | 5 |
| common-misc | 24 | 22 | 79 | 14 | 11 |
| email | 9 | 8 | 17 | 3 | 3 |
| auth-account | 6 | 5 | 16 | 3 | 5 |
| reader | 6 | 6 | 16 | 4 | 6 |
| resources-images | 3 | 3 | 34 | 0 | 2 |
| admin (exempt) | 395 | 305 | 1,428 | 27 | 10 |
| guide-mascot (exempt) | 86 | 74 | 443 | 5 | 3 |

## Files with the most strings

| File | Strings |
| --- | ---: |
| mystuff/restricted.php | 115 |
| scripts/restricted.js | 86 |
| lib/office-helpers.php | 73 |
| lib/office-admin-helpers.php | 48 |
| lib/guide-helpers.php | 47 |
| lite/restricted.php | 46 |
| scripts/office-admin.js | 39 |
| lib/guide-admin-helpers.php | 36 |
| lib/adventure-review-helpers.php | 23 |
| lib/news-admin-helpers.php | 19 |
| lib/datascrip-helpers.php | 15 |
| vised/vised.js | 12 |
| mystuff/messages.php | 12 |
| lib/restricted-helpers.php | 11 |
| vised/setup.js | 10 |
| lib/news-helpers.php | 8 |
| scripts/screen-editor.js | 8 |
| lib/charset-helpers.php | 6 |
| scripts/messages.js | 6 |
| ajax/officeadmin.php | 5 |
| news.php | 5 |
| auxfuncs.php | 5 |
| messagesfunc.php | 5 |
| searchadv.php | 4 |
| lib/site-config.php | 4 |

## Most repeated strings (candidates for shared `common.*` keys)

| Text | Times |
| --- | ---: |
| Choosology | 7 |
| Award DataScrip | 7 |
| New | 6 |
| That choice is not available. | 5 |
| Admin access required. | 4 |
| Unknown action. | 4 |
| Degree | 4 |
| Requirement | 4 |
| Recipient | 4 |
| Later | 4 |
| Next | 4 |
| Lab fax | 4 |
| application/json; charset=UTF-8 | 4 |
| Invalid request. | 3 |
| Could not save. | 3 |
| Invalid experiment id. | 3 |
| Experiment not found. | 3 |
| minor update | 3 |
| news post | 3 |
| Save changes | 3 |
| Publish | 3 |
| Lookup failed. | 3 |
| Grant Degree | 3 |
| New item | 3 |
| Got it | 3 |
| Choosology Lab | 3 |
| Content-Type: text/plain; charset=UTF-8 | 3 |
| (pointer: coarse) | 3 |
| px; left: - | 3 |
| Ctrl | 3 |

## By kind

- php-string: 367
- js-string: 167
- html-text: 162
- php-html:html-text: 15
- html-attr:aria-label: 6
- html-attr:label: 2
- html-attr:title: 1

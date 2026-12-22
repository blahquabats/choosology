# Word lists

`profanity-en.json` is the English list from https://github.com/dsojevic/profanity-list (MIT, `LICENSE-profanity-list.txt`), stored exactly as published.

- Fetched 2026-12-22 from the `main` branch, `en.json`
- SHA-256: `bcf8bfc09dd3f7480972cb041a4cba291a6ff16a6fbf29022d5d679e3c39502c`

Don't edit it. Everything the site changes about it (words ignored because they are everyday words, added words, categories) is in `lib/publish-check-words.php`. To update, replace the file and the hash above, then run `tests/Unit/PublishCheckTest.php`.

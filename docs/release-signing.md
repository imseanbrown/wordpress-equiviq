# Signed release archives

Tag builds stage the tested archive and its canonical release statement in a draft. Sign the exact statement with the separate Ed25519 and ML-DSA-65 archive keys from the approved offline signing store. Review the expected version, source commit and archive digest first. Publish only after the detached signatures have been uploaded to the draft and independently verified. Preserve the approved draft assets on retry.

```sh
archive=equiviq-wordpress-VERSION.zip
statement="$archive.release.json"
openssl pkeyutl -sign -rawin -inkey /offline/archive-ed25519.pem -in "$statement" -out "$statement.ed25519"
openssl pkeyutl -sign -rawin -inkey /offline/archive-ml-dsa-65.pem -in "$statement" -out "$statement.mldsa65"
```

Use OpenSSL 3.5 or later for the offline signing command. Install or upload only after independently verifying the release. Use Node.js 24 with ML-DSA support and obtain Equiviq's two public PEM keys through a trusted channel separate from the download. Retrieve the archive, release statement, and both signatures from the tagged release. Verify against the expected version and 40-character source commit before opening the archive.

```sh
node scripts/public-release.mjs verify VERSION SOURCE_COMMIT "$archive" \
  /trusted/archive-ed25519.pub.pem /trusted/archive-ml-dsa-65.pub.pem
```

Upload the verified local ZIP from **Plugins → Add New → Upload Plugin**. Keep the downloaded files in an operator-owned directory through verification and upload. This procedure applies to manual installs and updates. The existing WordPress updater still needs independent signature verification before extraction.

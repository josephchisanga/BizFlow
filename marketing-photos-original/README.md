# Original (uncompressed) marketing photos, dev only

Put the full-size photos you download from Unsplash / Pexels / Pixabay here,
then run:

    php bin/compress_images.php

It writes resized, compressed copies into `assets/marketing-photos/`.

**Do not deploy this folder.** It holds large originals only. It is kept out of
the web root and denied by its own `.htaccess`; only the compressed copies under
`assets/marketing-photos/` are ever served.

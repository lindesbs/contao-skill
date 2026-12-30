# Encoding of database values

Up to 5.7 user input is stored HTML-encoded in the database (`&#40;`, `&#60;`). Contao 6.0 stores
it raw and migrates existing data. This affects every place that outputs database values:

- HTML without escaping (`<?= $x ?>`, `|raw`, `autoescape false`, string concatenation in PHP) was
  mostly harmless up to 5.7 and is an XSS hole in 6.0. In PHP use `StringUtil::specialchars()`
  without further arguments: it leaves existing entities alone in 5.7 and encodes them in 6.0, which
  matches how each version stores its data.
- Non-HTML output (QR code, CSV, JSON, mail) shows visible entities in 5.7, e.g.
  `Miller &#40;Ltd&#41;`. Decode it with `StringUtil::revertInputEncoding()`. The method exists in
  both versions; on raw data in 6.0 it changes nothing except entities a user typed literally.

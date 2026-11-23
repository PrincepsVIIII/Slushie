# Spending comparison sprites

Commit 1 assets for the Spending in Perspective card. No application behavior is changed.

- 12 transparent cartoon sticker PNGs: three objects × full, ¾, ½, and ¼.
- Fractional variants retain the whole object and mute the portion to the right of the fill boundary.
- Intended display sizes: 40 CSS pixels on desktop and 32 CSS pixels on phones.
- The duck uses the revised classic rubber-bath-toy design. The dinosaur uses the revised molded-plastic-toy design.
- `manifest.json` maps stable object IDs and fraction keys to relative filenames. Decimal USD prices are estimates for the comparison feature, not currency conversion rates.
- `prompts.md` records the built-in imagegen prompts, references, and revisions.
- Open `preview.html` directly in a browser to review all variants on the app's `#191d20` card background, including both actual display sizes.
- `preview.png` provides the same asset review as a standalone image, including enlarged views and actual display sizes.

## Verification

All 12 sprites are square 1254 × 1254 PNGs with an alpha channel and both fully transparent and fully opaque pixels. Manifest filenames and all 36 preview image references were checked. The standalone review sheet was visually inspected at the 40px and 32px display sizes. The PNGs are the native imagegen outputs; fractional variants were generated as edits of their selected full master.

## Integration

Resolve sprite paths relative to this directory. Treat repeated sprites as decorative when adjacent text announces the object and quantity. Set explicit CSS dimensions and use `object-fit: contain`.

The application card, currency conversion, category dialog, and expansion/pagination belong to later review groups. The proposed comparison API and seed fixture remain backend dependencies.

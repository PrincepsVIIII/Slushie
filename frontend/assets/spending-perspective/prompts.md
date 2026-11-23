# Spending comparison sprite prompts

Generated with the built-in imagegen tool. Transparent background was requested for every call.

The slushie master was retained as generated. The initial duck and dinosaur were revised at Rowan's request: the duck should look more like a classic rubber duck, and the dinosaur more like a molded plastic toy. Only the revised masters are shipped.

## Initial masters

### slushie-full.png (selected)

```text
Use case: stylized-concept
Asset type: one small cartoon sticker sprite for the Slushie finance app.
Primary request: a FULL slushie drink, one complete object, fully colored. A chunky coral-orange paper cup, pale domed lid, bright icy turquoise slush, and one short coral straw. No face.
Scene/backdrop: genuinely transparent alpha background; no floor, no drop shadow, no checkerboard drawn into the image.
Style/medium: clean 2D cartoon sticker, simple flat colors with one modest cel-shaded area, bold dark charcoal outlines and a thin warm off-white outside sticker border. Friendly, polished and extremely readable at 32px.
Composition/framing: one isolated centered object on a square canvas, whole object visible, the object fills about 85% of the canvas with even clear padding. Straight-on with a slight three-quarter view. No tiny surface details.
Constraints: one object only; no text, logos, numbers, fractions, watermarks, decorative stars, additional objects, background, ground plane or cast shadow. Preserve actual transparency. This is the master silhouette for later fractional variants.
```

### rubber-duck-full.png (superseded by revision)

```text
Use case: stylized-concept
Asset type: one small cartoon sticker sprite for the Slushie finance app.
Input image: STYLE REFERENCE ONLY, not the subject to edit. Create a new object matching its clean 2D cartoon treatment, bold dark charcoal outline, thin warm off-white sticker border, saturated friendly colors and modest cel shading.
Scene/backdrop: genuinely transparent alpha background; no floor, no cast shadow, no checkerboard drawn into the image.
Composition/framing: exactly one complete isolated object centered on a square canvas, occupying about 85% of the canvas with clear padding, entire silhouette visible. Readable at 32px. Simple shapes, no tiny details.
Constraints: no drink or cup in this new image. No text, logos, numbers, fractions, watermarks, decorative elements, extra objects or background. Actual alpha transparency. This FULL colored object will be the master for fractional variants.
Primary request: a FULL classic yellow rubber bath duck, cheerful chunky silhouette, facing left in a slight three-quarter side view, round head, one small dark eye, orange beak, rounded body with a simple wing and short raised tail. A rubber toy, not a real bird. No water.
```

### tiny-dinosaur-full.png (superseded by revision)

```text
Use case: stylized-concept
Asset type: one small cartoon sticker sprite for the Slushie finance app.
Input image: STYLE REFERENCE ONLY, not the subject to edit. Create a new object matching its clean 2D cartoon treatment, bold dark charcoal outline, thin warm off-white sticker border, saturated friendly colors and modest cel shading.
Scene/backdrop: genuinely transparent alpha background; no floor, no cast shadow, no checkerboard drawn into the image.
Composition/framing: exactly one complete isolated object centered on a square canvas, occupying about 85% of the canvas with clear padding, entire silhouette visible. Readable at 32px. Simple shapes, no tiny details.
Constraints: no drink or cup in this new image. No text, logos, numbers, fractions, watermarks, decorative elements, extra objects or background. Actual alpha transparency. This FULL colored object will be the master for fractional variants.
Primary request: a FULL tiny mint-green plastic brontosaurus toy, friendly simple chunky silhouette, facing left in a slight three-quarter side view. A clearly recognizable long neck, small rounded head with one dark eye, a broad rounded body, four stubby toy legs, and a short tapering tail. Simplified plastic toy, not a real animal. No spots or intricate scales.
```

## Selected duck and dinosaur revisions

### rubber-duck-full.png

Reference: initial rubber-duck master; approved slushie style reference.

```text
Use case: precise-object-edit
Asset type: FULL transparent cartoon sticker sprite, classic rubber bath duck.
Input image 1: EDIT TARGET, the previous duck. Input image 2: STYLE REFERENCE ONLY, the approved slushie. Do not change or include the slushie.
Primary request: make this unmistakably a classic molded RUBBER DUCK toy, not a cartoon living bird. Use the familiar low, rounded boat-shaped bath-duck body with a small upturned solid tail, round compact head, small plain black bead-like eye, a short broad CLOSED orange molded bill, and just one simple shallow embossed teardrop wing. Bright yellow smooth rubber with restrained highlights. Slight three-quarter side view facing left. The bill has at most a single subtle closed seam, NO open mouth, NO smile, NO oversized expressive eye, NO individual feather shapes. A simple sturdy mass-produced bathtub toy.
Style: preserve the approved slushie's clean cartoon sticker style, dark charcoal outlines and thin warm off-white outside border. Simple shapes readable at 32px. Modest cel shading. Depict rubber through shape and one broad highlight, not photorealistic texture.
Composition: one complete toy centered on a square transparent canvas, clear padding around the entire silhouette, about 85% canvas occupancy.
Constraints: no water, puddle, bubbles, ground, cast shadow, text, logos or extra objects. Genuinely transparent alpha background, no checkerboard. Keep the full toy in color; fractional variants will be made separately.
```

### tiny-dinosaur-full.png

Reference: initial tiny-dinosaur master; approved slushie style reference.

```text
Use case: precise-object-edit
Asset type: FULL transparent cartoon sticker sprite, tiny molded plastic dinosaur TOY.
Input image 1: EDIT TARGET, the previous dinosaur. Input image 2: STYLE REFERENCE ONLY, the approved slushie. Do not change or include the slushie.
Primary request: make the dinosaur clearly a cheap solid molded PLASTIC TOY, not a smiling living character or plush mascot. Keep a recognizable long-necked green brontosaurus, but give it a stiffer fixed toy pose, a compact chunky injection-molded body, four short rigid peg-like legs with flat broad feet, a thick solid neck, blunt tail, small plain black painted dot eye, NO smile or animated expression. Add a restrained visible molded seam along its side and a couple of broad plastic highlights. Green plastic is the material throughout; no fabric, fuzz, skin texture or organic anatomy detail. Slight three-quarter side view facing left.
Style: preserve the approved slushie's clean cartoon sticker style, dark charcoal outlines and thin warm off-white outside border. Simplified shapes readable at 32px, modest cel shading. Clearly a miniature plastic figurine, while remaining a 2D sticker illustration.
Composition: one complete toy centered on a square transparent canvas, clear padding around the entire silhouette, about 85% canvas occupancy.
Constraints: no pedestal, floor, cast shadow, packaging, hands, text, logos or extra objects. Genuinely transparent alpha background, no checkerboard. Keep the full toy in color; fractional variants will be made separately.
```

## Fractional variants

Each variant references its selected full master. The whole object remains visible; the unfilled portion is muted.

### slushie-quarter.png

Reference: slushie-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 25% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 25% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

### slushie-half.png

Reference: slushie-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 50% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 50% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

### slushie-three-quarter.png

Reference: slushie-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 75% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 75% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

### rubber-duck-quarter.png

Reference: rubber-duck-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 25% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 25% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

### rubber-duck-half.png

Reference: rubber-duck-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 50% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 50% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

### rubber-duck-three-quarter.png

Reference: rubber-duck-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 75% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 75% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

### tiny-dinosaur-quarter.png

Reference: tiny-dinosaur-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 25% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 25% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

### tiny-dinosaur-half.png

Reference: tiny-dinosaur-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 50% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 50% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

### tiny-dinosaur-three-quarter.png

Reference: tiny-dinosaur-full.png.

```text
Use case: precise-object-edit
Asset type: fractional cartoon sticker sprite for a spending pictogram.
Input image: EDIT TARGET and exact master reference. Output this SAME object and SAME square canvas, not a new drawing.
Primary request: produce the 75% colored version of this exact sprite. Preserve the complete object silhouette, canvas dimensions, transparent alpha, scale, position, pose, eye, contours, outlines, warm off-white sticker border and all detail EXACTLY.
Change ONLY the interior color: retain the ORIGINAL full-color pixels in the LEFTMOST 75% of the object's visible bounding-box width. At that exact vertical boundary, change all interior colors to its RIGHT into muted neutral charcoal-gray tones, preserving light/dark shading. The remainder is clearly desaturated/dimmer, but still visible as the complete object. This is a crisp straight VERTICAL left-to-right fill, NOT a pie wedge, NOT a diagonal, NOT a horizontal top/bottom fill. Keep the existing outer border and dark outline intact on both sides.
Composition: exactly the same one centered whole object, same padding and canvas as the input. The fractional image must align with its full master when overlaid.
Constraints: do not crop, move, resize, rotate, re-pose, redraw, add text or a fraction label, add props, cut off parts, add ground, add a background or cast shadow. Clean genuinely transparent background; remove any detached stray specks outside the main sticker silhouette. No checkerboard. Keep the muted remainder opaque enough to read on #191d20.
```

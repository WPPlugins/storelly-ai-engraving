(function () {
  "use strict";

  var SVG_NS = "http://www.w3.org/2000/svg";

  function getConfig() {
    return window.SlaiConfig || {};
  }

  function getStrings(locale) {
    var cfg = getConfig();
    var catalogs = cfg.catalogs || {};
    var fallback = catalogs.en || cfg.i18n || {};
    var active = catalogs[locale] || cfg.i18n || {};
    var merged = {};
    Object.keys(fallback).forEach(function (k) {
      merged[k] = fallback[k];
    });
    Object.keys(active).forEach(function (k) {
      if (active[k]) {
        merged[k] = active[k];
      }
    });
    return merged;
  }

  function t(strings, key, vars) {
    var text = strings[key] || "";
    if (vars) {
      Object.keys(vars).forEach(function (name) {
        text = text.replace(new RegExp("\\{" + name + "\\}", "g"), String(vars[name]));
      });
    }
    return text;
  }

  function resolveFieldLabel(labelMap, locale) {
    if (typeof labelMap === "string") {
      return labelMap;
    }
    if (!labelMap || typeof labelMap !== "object") {
      return "";
    }
    return labelMap[locale] || labelMap.en || "";
  }

  function createSvgEl(tag, attrs, textContent) {
    var el = document.createElementNS(SVG_NS, tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        el.setAttribute(k, String(attrs[k]));
      });
    }
    if (typeof textContent === "string") {
      el.textContent = textContent;
    }
    return el;
  }

  function round2(n) {
    return Math.round(n * 100) / 100;
  }

  /**
   * Compute physical-mm layout for 1..3 engraving lines with auto-shrink & F11 min height check.
   */
  function computeLayout(preset, zoneW, zoneH, margin, rawLines) {
    var safeMargin = Math.min(margin, Math.min(zoneW, zoneH) * 0.35);
    var innerW = Math.max(4, zoneW - 2 * safeMargin);
    var innerH = Math.max(4, zoneH - 2 * safeMargin);

    if (preset.shape === "pendant") {
      innerW *= 0.84;
      innerH *= 0.84;
    }

    var active = [];
    (preset.fields || []).forEach(function (field, idx) {
      var val = (rawLines[idx] || "").trim().slice(0, field.max_chars || 40);
      if (val.length > 0) {
        active.push({
          index: idx,
          text: val,
          weight: Number(field.weight) || 1,
        });
      }
    });

    var lineCount = active.length;
    var baseSize = lineCount > 0 ? innerH / (lineCount + 0.65) : innerH * 0.35;
    baseSize = Math.min(baseSize, zoneH * 0.28);

    var computed = [];
    var minCapMm = null;
    var shrunk = false;
    var totalH = 0;
    var gapRatio = 0.35;

    active.forEach(function (entry) {
      var target = baseSize * entry.weight;
      var len = Math.max(1, Array.from(entry.text).length);
      var fitW = innerW / (len * 0.62);
      var size = Math.max(0.5, round2(Math.min(target, fitW)));

      if (fitW < target * 0.96) {
        shrunk = true;
      }

      var capMm = round2(size * 0.72);
      if (minCapMm === null || capMm < minCapMm) {
        minCapMm = capMm;
      }

      computed.push({
        index: entry.index,
        text: entry.text,
        fontSizeMm: size,
        capHeightMm: capMm,
      });
      totalH += size;
    });

    if (lineCount > 1) {
      totalH += (lineCount - 1) * (baseSize * gapRatio);
    }

    if (totalH > innerH && totalH > 0) {
      var scale = innerH / totalH;
      minCapMm = null;
      shrunk = true;
      computed.forEach(function (line) {
        line.fontSizeMm = Math.max(0.5, round2(line.fontSizeMm * scale));
        line.capHeightMm = round2(line.fontSizeMm * 0.72);
        if (minCapMm === null || line.capHeightMm < minCapMm) {
          minCapMm = line.capHeightMm;
        }
      });
      totalH = innerH;
    }

    var cursorY = (zoneH - totalH) / 2;
    var gap = baseSize * gapRatio;
    computed.forEach(function (line, i) {
      line.yMm = round2(cursorY + line.fontSizeMm * 0.5);
      cursorY += line.fontSizeMm + (i < lineCount - 1 ? gap : 0);
    });

    var minThreshold = Number(preset.min_text_height_mm) || 1.2;

    return {
      zoneW: round2(zoneW),
      zoneH: round2(zoneH),
      margin: round2(safeMargin),
      lines: computed,
      shrunk: shrunk,
      minThresholdMm: minThreshold,
      actualMinMm: minCapMm === null ? 0 : minCapMm,
      minHeightWarning: minCapMm !== null && minCapMm < minThreshold,
    };
  }

  function serializeSVG(svgEl, zoneW, zoneH) {
    var clone = svgEl.cloneNode(true);
    clone.setAttribute("xmlns", SVG_NS);
    clone.setAttribute("width", zoneW + "mm");
    clone.setAttribute("height", zoneH + "mm");
    clone.setAttribute("viewBox", "0 0 " + zoneW + " " + zoneH);
    return '<?xml version="1.0" encoding="UTF-8"?>\n' + new XMLSerializer().serializeToString(clone);
  }

  async function uploadToPrintcart(svgContent, designName, productId) {
    var config = getConfig();
    var storeToken = config.storeToken || "";
    var apiBase = config.apiBase || "https://api.printcart.com/v1";

    if (!storeToken || !productId) {
      return { skipped: true };
    }

    var blob = new Blob([svgContent], { type: "image/svg+xml;charset=utf-8" });
    var formData = new FormData();
    formData.append("design_file", blob, "storelly-engraving.svg");
    formData.append("name", designName);
    formData.append("product_id", productId);

    try {
      var response = await fetch(apiBase + "/designs", {
        method: "POST",
        headers: { "X-PrintCart-Unauth-Token": storeToken },
        body: formData,
      });

      if (!response.ok) {
        return { error: true, status: response.status };
      }

      var data = await response.json();
      data = data.data || data;
      var designImage = data.design_image || {};
      return {
        design_id: data.id || data.design_id || "",
        file_url: data.file_url || data.url || designImage.url || "",
      };
    } catch (err) {
      return { error: true };
    }
  }

  async function saveDesignLocally(payload) {
    var config = getConfig();
    var ajaxUrl = config.ajaxUrl || "";
    if (!ajaxUrl) {
      return { error: true };
    }

    var body = new URLSearchParams();
    body.append("action", "slai_save_design");
    body.append("nonce", payload.nonce || "");
    body.append("preset", payload.preset || "wood_board");
    body.append("material", payload.material || "wood");
    body.append("font", payload.font || "classic_single");
    body.append("locale", payload.locale || "en");
    body.append("zone_width_mm", String(payload.zoneW));
    body.append("zone_height_mm", String(payload.zoneH));
    body.append("margin_mm", String(payload.margin));
    body.append("printcart_design_id", payload.printcartDesignId || "");
    body.append("printcart_svg_url", payload.printcartSvgUrl || "");

    (payload.lines || []).forEach(function (val, idx) {
      body.append("lines[" + idx + "]", val);
    });

    try {
      var res = await fetch(ajaxUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString(),
      });
      var json = await res.json();
      if (!res.ok || !json || !json.success) {
        return {
          error: true,
          message: (json && json.data && json.data.message) || "",
        };
      }
      return json.data;
    } catch (err) {
      return { error: true, network: true };
    }
  }

  function initialize(builder) {
    var config = getConfig();
    var presets = config.presets || {};
    var materials = config.materials || {};
    var fonts = config.fonts || {};

    var locale = builder.getAttribute("data-locale") || config.locale || "en";
    var strings = getStrings(locale);
    var isRtl = builder.getAttribute("dir") === "rtl";

    var presetEl = builder.querySelector("[data-slai-preset]");
    var materialEl = builder.querySelector("[data-slai-material]");
    var fontEl = builder.querySelector("[data-slai-font]");
    var linesWrap = builder.querySelector("[data-slai-lines-wrap]");
    var previewSvg = builder.querySelector("[data-slai-preview]");
    var zoneBadge = builder.querySelector("[data-slai-zone-badge]");
    var curvedNote = builder.querySelector("[data-slai-curved-note]");
    var checkEl = builder.querySelector("[data-slai-check]");
    var statusEl = builder.querySelector("[data-slai-status]");
    var confirmBtn = builder.querySelector("[data-slai-confirm]");
    var downloadBtn = builder.querySelector("[data-slai-download]");
    var advBtn = builder.querySelector("[data-slai-advanced-toggle]");

    var localIdInput = builder.querySelector("[data-slai-local-design-id]");
    var designIdInput = builder.querySelector("[data-slai-design-id]");
    var svgUrlInput = builder.querySelector("[data-slai-svg-url]");
    var nonceInput = builder.querySelector("[data-slai-nonce]");
    var requiredInput = builder.querySelector("[data-slai-required]");

    var productId = builder.getAttribute("data-product-id") || "";
    var isRequired = builder.getAttribute("data-required") !== "0";

    var state = {
      presetKey: (presetEl && presetEl.value) || builder.getAttribute("data-preset") || "wood_board",
      zoneW: Number(builder.getAttribute("data-zone-width-mm")) || 180,
      zoneH: Number(builder.getAttribute("data-zone-height-mm")) || 110,
      margin: Number(builder.getAttribute("data-margin-mm")) || 10,
    };

    function getActivePreset() {
      return presets[state.presetKey] || presets.wood_board || {
        id: "wood_board",
        shape: "board",
        default_material: "wood",
        default_font: "classic_single",
        zone_width_mm: 180,
        zone_height_mm: 110,
        margin_mm: 10,
        min_text_height_mm: 3.0,
        curved_surface: false,
        fields: [],
      };
    }

    function getLineValues() {
      var inputs = builder.querySelectorAll("[data-slai-line]");
      var vals = [];
      inputs.forEach(function (inp) {
        vals.push(inp.value || "");
      });
      return vals;
    }

    function setStatus(message, isError) {
      if (!statusEl) return;
      statusEl.textContent = message;
      statusEl.classList.toggle("slai-status-error", Boolean(isError));
      statusEl.classList.toggle("slai-status-ok", !isError && Boolean(message));
    }

    function clearSavedDesign() {
      if (localIdInput) localIdInput.value = "";
      if (designIdInput) designIdInput.value = "";
      if (svgUrlInput) svgUrlInput.value = "";
      if (confirmBtn) confirmBtn.textContent = t(strings, "confirm_btn");
    }

    function rebuildLineFields(preset) {
      if (!linesWrap) return;
      linesWrap.innerHTML = "";
      (preset.fields || []).forEach(function (field, idx) {
        var row = document.createElement("label");
        row.className = "slai-field slai-line-field";
        row.setAttribute("data-slai-line-row", String(idx));

        var header = document.createElement("span");
        header.className = "slai-line-header";

        var lbl = document.createElement("span");
        lbl.setAttribute("data-slai-line-label", "");
        lbl.textContent = resolveFieldLabel(field.field_label, locale);

        var meta = document.createElement("small");
        meta.className = "slai-line-meta";
        meta.textContent = field.required ? t(strings, "required_tag") : t(strings, "optional_tag");

        header.appendChild(lbl);
        header.appendChild(meta);

        var input = document.createElement("input");
        input.type = "text";
        input.maxLength = field.max_chars || 40;
        input.value = field.default || "";
        input.placeholder = t(strings, "empty_placeholder");
        input.setAttribute("data-slai-line", String(idx));
        if (field.required) {
          input.required = true;
        }

        var countEl = document.createElement("small");
        countEl.className = "slai-char-count";
        countEl.setAttribute("data-slai-char-count", "");
        var left = Math.max(0, input.maxLength - Array.from(input.value).length);
        countEl.textContent = t(strings, "chars_remaining", { count: left });

        input.addEventListener("input", function () {
          var remaining = Math.max(0, input.maxLength - Array.from(input.value).length);
          countEl.textContent = t(strings, "chars_remaining", { count: remaining });
          clearSavedDesign();
          render();
        });

        row.appendChild(header);
        row.appendChild(input);
        row.appendChild(countEl);
        linesWrap.appendChild(row);
      });
    }

    function bindExistingLineInputs() {
      builder.querySelectorAll("[data-slai-line]").forEach(function (inp) {
        var row = inp.closest("[data-slai-line-row]");
        var countEl = row ? row.querySelector("[data-slai-char-count]") : null;
        inp.addEventListener("input", function () {
          if (countEl) {
            var remaining = Math.max(0, inp.maxLength - Array.from(inp.value).length);
            countEl.textContent = t(strings, "chars_remaining", { count: remaining });
          }
          clearSavedDesign();
          render();
        });
      });
    }

    function render() {
      var preset = getActivePreset();
      var matKey = (materialEl && materialEl.value) || preset.default_material || "wood";
      var mat = materials[matKey] || materials.wood || { surface: "#d8b27a", ink: "#4a2e16", border: "#9e6f3a" };
      var fontKey = (fontEl && fontEl.value) || preset.default_font || "classic_single";
      var fontObj = fonts[fontKey] || fonts.classic_single || { stack: "Georgia, serif", stroke_type: "single-line" };

      var rawLines = getLineValues();
      var layout = computeLayout(preset, state.zoneW, state.zoneH, state.margin, rawLines);

      if (zoneBadge) {
        zoneBadge.textContent = t(strings, "zone_badge", { w: layout.zoneW, h: layout.zoneH });
      }
      if (curvedNote) {
        curvedNote.hidden = !preset.curved_surface;
      }

      // Render physical-mm SVG preview
      if (previewSvg) {
        previewSvg.setAttribute("viewBox", "0 0 " + layout.zoneW + " " + layout.zoneH);
        previewSvg.setAttribute("data-preset", preset.id);
        previewSvg.setAttribute("data-material", matKey);
        previewSvg.setAttribute("data-zone-mm", layout.zoneW + "x" + layout.zoneH);
        previewSvg.innerHTML = "";

        var zoneGroup = createSvgEl("g", { id: "engraving-zone" });
        if (preset.shape === "pendant") {
          var cx = round2(layout.zoneW / 2);
          var cy = round2(layout.zoneH / 2);
          var r = round2(Math.min(layout.zoneW, layout.zoneH) / 2 - 0.5);
          var sr = Math.max(2, round2(r - layout.margin));
          zoneGroup.appendChild(createSvgEl("circle", {
            cx: cx, cy: cy, r: r,
            fill: mat.surface, stroke: mat.border, "stroke-width": 0.4,
          }));
          zoneGroup.appendChild(createSvgEl("circle", {
            cx: cx, cy: cy, r: sr,
            fill: "none", stroke: mat.border, "stroke-width": 0.3, "stroke-dasharray": "1.2 1.2",
          }));
        } else {
          var rx = preset.shape === "board" ? round2(Math.min(layout.zoneW, layout.zoneH) * 0.08) : (preset.shape === "tumbler" ? 3 : 2);
          zoneGroup.appendChild(createSvgEl("rect", {
            x: 0.5, y: 0.5,
            width: round2(layout.zoneW - 1),
            height: round2(layout.zoneH - 1),
            rx: rx,
            fill: mat.surface, stroke: mat.border, "stroke-width": 0.5,
          }));
          zoneGroup.appendChild(createSvgEl("rect", {
            x: layout.margin, y: layout.margin,
            width: round2(Math.max(2, layout.zoneW - 2 * layout.margin)),
            height: round2(Math.max(2, layout.zoneH - 2 * layout.margin)),
            rx: Math.max(1, round2(rx * 0.6)),
            fill: "none", stroke: mat.border, "stroke-width": 0.35, "stroke-dasharray": "2 1.5",
          }));
        }
        previewSvg.appendChild(zoneGroup);

        var textGroup = createSvgEl("g", {
          id: "engraving-text",
          direction: isRtl ? "rtl" : "ltr",
        });

        var centerX = round2(layout.zoneW / 2);
        layout.lines.forEach(function (line) {
          var isOutline = fontObj.stroke_type === "outline";
          textGroup.appendChild(createSvgEl("text", {
            x: centerX,
            y: line.yMm,
            "text-anchor": "middle",
            "dominant-baseline": "central",
            "font-family": fontObj.stack,
            "font-size": line.fontSizeMm,
            fill: isOutline ? "none" : mat.ink,
            stroke: isOutline ? mat.ink : "none",
            "stroke-width": isOutline ? "0.25" : "0",
            "unicode-bidi": "plaintext",
          }, line.text));
        });
        previewSvg.appendChild(textGroup);
      }

      // F11 lightweight engraving check feedback
      if (checkEl) {
        checkEl.classList.remove("slai-check-warn", "slai-check-pass");
        if (layout.lines.length === 0) {
          checkEl.textContent = "";
        } else if (layout.minHeightWarning) {
          checkEl.classList.add("slai-check-warn");
          checkEl.textContent = t(strings, "min_height_warning", {
            actual: layout.actualMinMm,
            min: layout.minThresholdMm,
          });
        } else {
          checkEl.classList.add("slai-check-pass");
          var passMsg = t(strings, "check_ok", {
            actual: layout.actualMinMm,
            min: layout.minThresholdMm,
          });
          if (layout.shrunk) {
            passMsg += " " + t(strings, "shrunk_notice", { size: layout.actualMinMm });
          }
          checkEl.textContent = passMsg;
        }
      }

      return layout;
    }

    function attachToProductForm() {
      var productForm = builder.closest("form.cart") || document.querySelector("form.cart");
      if (!productForm) return;

      // Move hidden fields into the WooCommerce cart form if shortcode sits outside form.cart.
      if (!builder.closest("form.cart")) {
        [localIdInput, designIdInput, svgUrlInput, nonceInput, requiredInput].forEach(function (field) {
          if (field) {
            productForm.appendChild(field);
          }
        });
      }

      productForm.addEventListener("submit", function (event) {
        if (!isRequired) return;
        var hasLocal = localIdInput && localIdInput.value;
        var hasDesign = designIdInput && designIdInput.value;
        if (!hasLocal && !hasDesign) {
          event.preventDefault();
          setStatus(t(strings, "confirm_before_cart"), true);
        }
      });
    }

    if (presetEl && presetEl.tagName === "SELECT") {
      presetEl.addEventListener("change", function () {
        state.presetKey = presetEl.value;
        var nextPreset = getActivePreset();
        state.zoneW = Number(nextPreset.zone_width_mm) || 180;
        state.zoneH = Number(nextPreset.zone_height_mm) || 110;
        state.margin = Number(nextPreset.margin_mm) || 10;
        if (materialEl && nextPreset.default_material) {
          materialEl.value = nextPreset.default_material;
        }
        if (fontEl && nextPreset.default_font) {
          fontEl.value = nextPreset.default_font;
        }
        rebuildLineFields(nextPreset);
        clearSavedDesign();
        render();
      });
    }

    if (materialEl) {
      materialEl.addEventListener("change", function () {
        clearSavedDesign();
        render();
      });
    }
    if (fontEl) {
      fontEl.addEventListener("change", function () {
        clearSavedDesign();
        render();
      });
    }

    if (advBtn) {
      advBtn.addEventListener("click", function () {
        builder.classList.toggle("slai-advanced-open");
      });
    }

    if (confirmBtn) {
      confirmBtn.addEventListener("click", async function () {
        var rawLines = getLineValues();
        if (!rawLines[0] || !rawLines[0].trim()) {
          setStatus(t(strings, "required_error"), true);
          return;
        }

        confirmBtn.disabled = true;
        setStatus(t(strings, "saving_status"), false);

        var preset = getActivePreset();
        var matKey = (materialEl && materialEl.value) || preset.default_material;
        var fontKey = (fontEl && fontEl.value) || preset.default_font;
        var svgContent = serializeSVG(previewSvg, state.zoneW, state.zoneH);
        var designName = preset.id + ": " + rawLines.filter(Boolean).join(" | ") + " (" + matKey + ")";

        // 1. Upload to Printcart API when storeToken + Printcart product_id are configured.
        var pcResult = await uploadToPrintcart(svgContent, designName, productId);
        var pcDesignId = pcResult && pcResult.design_id ? pcResult.design_id : "";
        var pcSvgUrl = pcResult && pcResult.file_url ? pcResult.file_url : "";
        var pcFailed = Boolean(pcResult && pcResult.error);

        // 2. Persist sanitized physical-mm SVG & metadata to WooCommerce store storage.
        var localResult = await saveDesignLocally({
          nonce: nonceInput ? nonceInput.value : "",
          preset: preset.id,
          material: matKey,
          font: fontKey,
          locale: locale,
          zoneW: state.zoneW,
          zoneH: state.zoneH,
          margin: state.margin,
          lines: rawLines,
          printcartDesignId: pcDesignId,
          printcartSvgUrl: pcSvgUrl,
        });

        if (localResult && localResult.local_design_id) {
          if (localIdInput) localIdInput.value = localResult.local_design_id;
          if (designIdInput) designIdInput.value = localResult.design_id || pcDesignId || localResult.local_design_id;
          if (svgUrlInput) svgUrlInput.value = localResult.svg_url || pcSvgUrl;

          confirmBtn.textContent = t(strings, "confirmed_btn");
          if (pcDesignId) {
            setStatus(t(strings, "saved_printcart_status"), false);
          } else if (pcFailed) {
            setStatus(t(strings, "saved_fallback_status"), false);
          } else {
            setStatus(t(strings, "saved_status"), false);
          }
        } else if (pcDesignId) {
          // Fallback if local AJAX unavailable while Printcart succeeded.
          if (designIdInput) designIdInput.value = pcDesignId;
          if (svgUrlInput) svgUrlInput.value = pcSvgUrl;
          confirmBtn.textContent = t(strings, "confirmed_btn");
          setStatus(t(strings, "saved_printcart_status"), false);
        } else {
          clearSavedDesign();
          var errMsg = (localResult && localResult.message)
            ? localResult.message
            : (localResult && localResult.network ? t(strings, "network_error") : t(strings, "save_error"));
          setStatus(errMsg, true);
        }

        confirmBtn.disabled = false;
      });
    }

    if (downloadBtn) {
      downloadBtn.addEventListener("click", function () {
        var preset = getActivePreset();
        var source = serializeSVG(previewSvg, state.zoneW, state.zoneH);
        var blob = new Blob([source], { type: "image/svg+xml;charset=utf-8" });
        var url = URL.createObjectURL(blob);
        var link = document.createElement("a");
        link.href = url;
        link.download = "storelly-" + preset.id + "-engraving.svg";
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
      });
    }

    bindExistingLineInputs();
    attachToProductForm();
    render();
  }

  document.querySelectorAll("[data-slai-builder]").forEach(initialize);
})();

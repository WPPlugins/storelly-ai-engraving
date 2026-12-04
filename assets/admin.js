(function () {
  "use strict";

  var cfg = window.SlaiAdminConfig || {};
  var i18n = cfg.i18n || {};

  // Sync color picker with hex text input in Settings tab.
  var picker = document.querySelector("[data-slai-color-picker]");
  var hexInput = document.querySelector("[data-slai-color-hex]");
  if (picker && hexInput) {
    picker.addEventListener("input", function () {
      hexInput.value = picker.value;
    });
    hexInput.addEventListener("input", function () {
      if (/^#[0-9a-fA-F]{6}$/.test(hexInput.value.trim())) {
        picker.value = hexInput.value.trim();
        hexInput.setCustomValidity("");
      } else {
        hexInput.setCustomValidity(i18n.invalidHexColor || "");
      }
    });
  }

  // Cloud Connect & Disconnect handlers (Plans & Cloud Account tab).
  var connectBtn = document.querySelector("[data-slai-cloud-connect]");
  var disconnectBtn = document.querySelector("[data-slai-cloud-disconnect]");
  var cloudSpinner = document.querySelector("[data-slai-cloud-spinner]");
  var cloudStatusEl = document.querySelector("[data-slai-cloud-status]");

  function setCloudStatus(msg, isError) {
    if (!cloudStatusEl) return;
    cloudStatusEl.textContent = msg;
    cloudStatusEl.classList.toggle("slai-status-error", Boolean(isError));
    cloudStatusEl.classList.toggle("slai-status-ok", !isError && Boolean(msg));
  }

  function handleCloudAction(action, btn, pendingMsg) {
    if (!btn) return;
    btn.disabled = true;
    if (cloudSpinner) cloudSpinner.classList.add("is-active");
    setCloudStatus(pendingMsg || "", false);

    var body = new URLSearchParams();
    body.append("action", action);
    body.append("nonce", cfg.cloudNonce || cfg.nonce || "");

    fetch(cfg.ajaxUrl, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString(),
    })
      .then(function (res) {
        return res.json().then(function (json) {
          return { ok: res.ok, json: json };
        });
      })
      .then(function (result) {
        if (result.ok && result.json && result.json.success) {
          window.location.reload();
        } else {
          var errMsg =
            (result.json && result.json.data && result.json.data.message) ||
            i18n.cloudActionFailed ||
            "";
          setCloudStatus(errMsg, true);
          btn.disabled = false;
          if (cloudSpinner) cloudSpinner.classList.remove("is-active");
        }
      })
      .catch(function () {
        setCloudStatus(i18n.cloudNetworkError || "", true);
        btn.disabled = false;
        if (cloudSpinner) cloudSpinner.classList.remove("is-active");
      });
  }

  if (connectBtn) {
    connectBtn.addEventListener("click", function () {
      handleCloudAction("slai_cloud_connect", connectBtn, i18n.cloudConnecting || "");
    });
  }

  if (disconnectBtn) {
    disconnectBtn.addEventListener("click", function () {
      if (window.confirm(i18n.cloudDisconnectConfirm || "")) {
        handleCloudAction("slai_cloud_disconnect", disconnectBtn, i18n.cloudDisconnecting || "");
      }
    });
  }

  // 4-step AI Setup Wizard interactions.
  var wizard = document.querySelector("[data-slai-wizard]");
  if (!wizard) {
    return;
  }

  var productSelect = wizard.querySelector("[data-slai-wizard-product]");
  var titleInput = wizard.querySelector("[data-slai-wizard-title]");
  var descInput = wizard.querySelector("[data-slai-wizard-desc]");
  var localeSelect = wizard.querySelector("[data-slai-wizard-locale]");
  var suggestBtn = wizard.querySelector("[data-slai-ai-suggest-btn]");
  var pausedBanner = wizard.querySelector("[data-slai-ai-paused]");
  var statusEl = wizard.querySelector("[data-slai-wizard-status]");
  var reasonsEl = wizard.querySelector("[data-slai-ai-reasons]");

  var applyPreset = wizard.querySelector("[data-slai-apply-preset]");
  var applyMaterial = wizard.querySelector("[data-slai-apply-material]");
  var applyFont = wizard.querySelector("[data-slai-apply-font]");
  var applyMode = wizard.querySelector("[data-slai-apply-mode]");
  var applyWidth = wizard.querySelector("[data-slai-apply-width]");
  var applyHeight = wizard.querySelector("[data-slai-apply-height]");
  var applyMargin = wizard.querySelector("[data-slai-apply-margin]");
  var applyPcId = wizard.querySelector("[data-slai-apply-pc-id]");
  var applyBtn = wizard.querySelector("[data-slai-apply-btn]");

  var verifyOutput = wizard.querySelector("[data-slai-verify-output]");
  var verifyShortcode = wizard.querySelector("[data-slai-verify-shortcode]");
  var verifyLink = wizard.querySelector("[data-slai-verify-link]");

  function setStatus(msg, isError) {
    if (!statusEl) return;
    statusEl.textContent = msg;
    statusEl.classList.toggle("slai-status-error", Boolean(isError));
    statusEl.classList.toggle("slai-status-ok", !isError && Boolean(msg));
  }

  // When merchant switches preset manually in Step 3, prefill dimensions from preset defaults.
  if (applyPreset && cfg.presets) {
    applyPreset.addEventListener("change", function () {
      var p = cfg.presets[applyPreset.value];
      if (!p) return;
      if (applyMaterial && p.default_material) applyMaterial.value = p.default_material;
      if (applyFont && p.default_font) applyFont.value = p.default_font;
      if (applyWidth && p.zone_width_mm) applyWidth.value = p.zone_width_mm;
      if (applyHeight && p.zone_height_mm) applyHeight.value = p.zone_height_mm;
      if (applyMargin && p.margin_mm) applyMargin.value = p.margin_mm;
    });
  }

  if (suggestBtn) {
    suggestBtn.addEventListener("click", async function () {
      suggestBtn.disabled = true;
      if (pausedBanner) pausedBanner.hidden = true;
      setStatus(i18n.suggesting || "", false);

      var body = new URLSearchParams();
      body.append("action", "slai_ai_suggest");
      body.append("nonce", cfg.nonce || "");
      body.append("product_id", productSelect ? productSelect.value : "0");
      body.append("title", titleInput ? titleInput.value : "");
      body.append("description", descInput ? descInput.value : "");
      body.append("locale", localeSelect ? localeSelect.value : "en");

      try {
        var res = await fetch(cfg.ajaxUrl, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString(),
        });
        var json = await res.json();
        if (!res.ok || !json || !json.success) {
          setStatus((json && json.data && json.data.message) || i18n.suggestError || "", true);
          suggestBtn.disabled = false;
          return;
        }

        var s = json.data;
        if (s.ai_paused && s.paused_banner && pausedBanner) {
          pausedBanner.textContent = s.paused_banner;
          pausedBanner.hidden = false;
        }

        if (applyPreset && s.preset) applyPreset.value = s.preset;
        if (applyMaterial && s.material) applyMaterial.value = s.material;
        if (applyFont && s.font) applyFont.value = s.font;
        if (applyMode && s.mode) applyMode.value = s.mode;
        if (applyWidth && s.zone_width_mm) applyWidth.value = s.zone_width_mm;
        if (applyHeight && s.zone_height_mm) applyHeight.value = s.zone_height_mm;
        if (applyMargin && s.margin_mm) applyMargin.value = s.margin_mm;

        if (reasonsEl && s.rationales) {
          reasonsEl.innerHTML = "";
          var ul = document.createElement("ul");
          ["preset", "zone", "font", "material"].forEach(function (key) {
            if (s.rationales[key]) {
              var li = document.createElement("li");
              li.textContent = s.rationales[key];
              ul.appendChild(li);
            }
          });
          reasonsEl.appendChild(ul);
          reasonsEl.hidden = false;
        }

        setStatus(i18n.suggestReady || "", false);
      } catch (err) {
        setStatus(i18n.suggestError || "", true);
      }

      suggestBtn.disabled = false;
    });
  }

  if (applyBtn) {
    applyBtn.addEventListener("click", async function () {
      applyBtn.disabled = true;
      setStatus(i18n.applying || "", false);

      var body = new URLSearchParams();
      body.append("action", "slai_ai_apply");
      body.append("nonce", cfg.nonce || "");
      body.append("product_id", productSelect ? productSelect.value : "0");
      body.append("preset", applyPreset ? applyPreset.value : "wood_board");
      body.append("material", applyMaterial ? applyMaterial.value : "wood");
      body.append("font", applyFont ? applyFont.value : "classic_single");
      body.append("mode", applyMode ? applyMode.value : "simple");
      body.append("zone_width_mm", applyWidth ? applyWidth.value : "180");
      body.append("zone_height_mm", applyHeight ? applyHeight.value : "110");
      body.append("margin_mm", applyMargin ? applyMargin.value : "10");
      body.append("printcart_product_id", applyPcId ? applyPcId.value : "");

      try {
        var res = await fetch(cfg.ajaxUrl, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString(),
        });
        var json = await res.json();
        if (!res.ok || !json || !json.success) {
          setStatus((json && json.data && json.data.message) || i18n.applyError || "", true);
          applyBtn.disabled = false;
          return;
        }

        var d = json.data;
        if (verifyOutput) verifyOutput.hidden = false;
        if (verifyShortcode) verifyShortcode.textContent = d.shortcode || "";
        if (verifyLink) {
          if (d.product_url) {
            verifyLink.href = d.product_url;
            verifyLink.hidden = false;
          } else {
            verifyLink.hidden = true;
          }
        }
        setStatus(i18n.applied || "", false);
      } catch (err) {
        setStatus(i18n.applyError || "", true);
      }

      applyBtn.disabled = false;
    });
  }
})();

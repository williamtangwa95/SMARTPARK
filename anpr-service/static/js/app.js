/* SmartPark ANPR Testing Lab - Frontend Logic (jQuery + AJAX) */
(function ($) {
  "use strict";

  const state = {
    meta: null,
    settings: null,
    diagnostics: null,
    images: [],
    results: [],
    selectedFiles: [],
    activeModalResultId: null,
  };

  let verifyModalInstance = null;

  // ------------------------------------------------------------------
  // Utilities
  // ------------------------------------------------------------------
  function escapeHtml(str) {
    if (str === null || str === undefined) return "";
    return String(str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function formatBytes(bytes) {
    if (!bytes && bytes !== 0) return "-";
    if (bytes < 1024) return bytes + " B";
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + " KB";
    return (bytes / (1024 * 1024)).toFixed(2) + " MB";
  }

  function statusBadgeHtml(status) {
    const map = {
      "EXACT MATCH": "status-exact",
      "PARTIAL MATCH": "status-partial",
      "INCORRECT": "status-incorrect",
      "NOT DETECTED": "status-not-detected",
      "UNVERIFIED": "status-unverified",
    };
    const cls = map[status] || "status-not-detected";
    return `<span class="status-badge ${cls}">${escapeHtml(status || "UNKNOWN")}</span>`;
  }

  function plateBadgeHtml(plate, fallbackText) {
    if (!plate) {
      return `<span class="plate-badge plate-badge-empty">${escapeHtml(fallbackText || "Not Detected")}</span>`;
    }
    return `<span class="plate-badge">${escapeHtml(plate)}</span>`;
  }

  function showAlert(message, type) {
    const cls = type || "info";
    const id = "alert-" + Date.now();
    const html = `
      <div id="${id}" class="alert alert-${cls} alert-dismissible fade show py-2 small" role="alert">
        ${escapeHtml(message)}
        <button type="button" class="btn-close btn-close-sm" data-bs-dismiss="alert"></button>
      </div>`;
    $("#toastContainer").prepend(html);
    setTimeout(function () {
      $("#" + id).alert("close");
    }, 6000);
  }

  // ------------------------------------------------------------------
  // Navigation
  // ------------------------------------------------------------------
  function navigateTo(viewName) {
    $(".section-view").removeClass("active");
    $("#view-" + viewName).addClass("active");
    $(".sp-nav-pills .nav-link").removeClass("active");
    $(`.sp-nav-pills .nav-link[data-nav="${viewName}"]`).addClass("active");

    if (viewName !== "camera" && camState.autoScan) {
      pauseAutoScan();
    }
    if (viewName === "dashboard") loadStats();
    if (viewName === "camera") refreshCameraDevices();
    if (viewName === "upload") loadImages();
    if (viewName === "testing") loadImages();
    if (viewName === "history") loadResults();
    if (viewName === "diagnostics") loadDiagnostics();
    if (viewName === "settings") loadSettings();
  }

  $(document).on("click", "[data-nav]", function (e) {
    e.preventDefault();
    const target = $(this).data("nav");
    if (target) navigateTo(target);
  });

  // ------------------------------------------------------------------
  // Initial Metadata & Global Diagnostics Banner
  // ------------------------------------------------------------------
  function loadMeta() {
    $.getJSON("/api/meta", function (data) {
      state.meta = data;
      const $tags = $("#uploadTagsContainer").empty();
      (data.condition_tags || []).forEach(function (tag) {
        const id = "tag-" + tag.replace(/\s+/g, "-").toLowerCase();
        $tags.append(`
          <div class="form-check form-check-inline m-0">
            <input class="form-check-input upload-tag-chk" type="checkbox" id="${id}" value="${escapeHtml(tag)}">
            <label class="form-check-label small" for="${id}">${escapeHtml(tag)}</label>
          </div>
        `);
      });
    });
  }

  function updateGlobalEngineBanner(diag) {
    const $banner = $("#globalEngineBanner");
    const $text = $("#globalEngineBannerText");
    if (!diag) return;
    if (diag.ready) {
      $banner.addClass("d-none").removeClass("d-flex");
    } else {
      $banner
        .removeClass("d-none alert-success alert-danger alert-warning")
        .addClass("d-flex " + (diag.installed ? "alert-warning" : "alert-danger"));
      const msg = "PaddleOCR (rapidocr-onnxruntime) is not ready. Check System Diagnostics for installation status.";
      $text.html(`<i class="bi bi-exclamation-triangle-fill me-2"></i><strong>Engine Attention Required:</strong> ${escapeHtml(msg)}`);
    }
  }

  // ------------------------------------------------------------------
  // 1. Dashboard Statistics
  // ------------------------------------------------------------------
  function loadStats() {
    $.getJSON("/api/stats", function (res) {
      const s = res.stats || {};
      $("#kpiTotalTested").text(s.total_tested ?? 0);
      $("#kpiTotalDetected").text(s.total_detected ?? 0);
      $("#kpiExactMatches").text(s.exact_matches ?? 0);
      $("#kpiPartialMatches").text(s.partial_matches ?? 0);
      $("#kpiIncorrect").text(s.incorrect ?? 0);
      $("#kpiNotDetected").text(s.not_detected ?? 0);
      $("#kpiUnverified").text(s.unverified ?? 0);

      const exactAcc = Number(s.exact_match_accuracy || 0).toFixed(1);
      const detRate = Number(s.detection_rate || 0).toFixed(1);
      const topNRate = Number(s.top_n_hit_rate || 0).toFixed(1);

      $("#kpiExactAccuracy").text(exactAcc + "%");
      $("#barExactAccuracy").css("width", exactAcc + "%");
      $("#kpiTopNHitRate").text(topNRate + "%");

      $("#kpiDetectionRate").text(detRate + "%");
      $("#barDetectionRate").css("width", detRate + "%");

      $("#kpiAvgTime").text(s.avg_processing_time_ms !== null && s.avg_processing_time_ms !== undefined ? s.avg_processing_time_ms + " ms" : "N/A");
      $("#kpiAvgConfidence").text(s.avg_confidence !== null && s.avg_confidence !== undefined ? s.avg_confidence + "%" : "N/A");

      // Category breakdown
      const $catBody = $("#categoryBreakdownBody").empty();
      const cats = s.category_breakdown || [];
      if (!cats.length) {
        $catBody.html('<tr><td colspan="7" class="text-center text-muted py-3">No test results recorded yet.</td></tr>');
      } else {
        cats.forEach(function (c) {
          $catBody.append(`
            <tr>
              <td class="fw-semibold">${escapeHtml(c.category)}</td>
              <td class="text-center">${c.tested}</td>
              <td class="text-center">${c.detected}</td>
              <td class="text-center text-success fw-semibold">${c.exact}</td>
              <td class="text-center text-warning fw-semibold">${c.partial}</td>
              <td class="text-center">${c.detection_rate}%</td>
              <td class="text-center fw-bold">${c.exact_match_accuracy}%</td>
            </tr>
          `);
        });
      }

      // Common confusions
      const $conf = $("#confusionList").empty();
      const confs = s.common_confusions || [];
      if (!confs.length) {
        $conf.html('<span class="text-muted">No character confusion errors recorded yet.</span>');
      } else {
        confs.forEach(function (item) {
          $conf.append(`
            <div class="d-flex justify-content-between align-items-center border-bottom py-1">
              <span class="font-monospace fw-semibold">${escapeHtml(item.pattern)}</span>
              <span class="badge bg-danger-subtle text-danger">${item.count}x</span>
            </div>
          `);
        });
      }
    });
  }

  $("#btnRefreshDashboard").on("click", loadStats);

  // ------------------------------------------------------------------
  // 2. Upload Images & Client-Side Previews
  // ------------------------------------------------------------------
  function renderPreUploadPreviews() {
    const $grid = $("#preUploadPreviewGrid").empty();
    const files = state.selectedFiles;
    $("#previewCountBadge").text(files.length + " selected");
    $("#singleActualPlateWrapper").toggleClass("d-none", files.length > 1);

    if (!files.length) {
      $grid.html('<div class="col-12 text-center text-muted py-4">Select one or more images to preview filenames, file sizes, and thumbnails before uploading.</div>');
      return;
    }

    files.forEach(function (file, idx) {
      const cardId = "preview-img-" + idx;
      $grid.append(`
        <div class="col-6 col-md-4">
          <div class="border rounded p-2 h-100 bg-white">
            <img id="${cardId}" class="thumb-img mb-2" alt="Preview" />
            <div class="small fw-semibold text-truncate" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}</div>
            <div class="small text-muted">${formatBytes(file.size)}</div>
          </div>
        </div>
      `);
      const reader = new FileReader();
      reader.onload = function (e) {
        $("#" + cardId).attr("src", e.target.result);
      };
      reader.readAsDataURL(file);
    });
  }

  $("#dropzone").on("click", function () {
    $("#imageFileInput").trigger("click");
  });

  $("#imageFileInput").on("change", function (e) {
    state.selectedFiles = Array.from(e.target.files || []);
    renderPreUploadPreviews();
  });

  $("#dropzone")
    .on("dragover dragenter", function (e) {
      e.preventDefault();
      e.stopPropagation();
      $(this).addClass("dragover");
    })
    .on("dragleave drop", function (e) {
      e.preventDefault();
      e.stopPropagation();
      $(this).removeClass("dragover");
    })
    .on("drop", function (e) {
      const dt = e.originalEvent.dataTransfer;
      if (dt && dt.files && dt.files.length) {
        state.selectedFiles = Array.from(dt.files);
        renderPreUploadPreviews();
      }
    });

  $("#btnClearPreview").on("click", function () {
    state.selectedFiles = [];
    $("#imageFileInput").val("");
    $("#uploadActualPlate").val("");
    $("#uploadNotes").val("");
    $(".upload-tag-chk").prop("checked", false);
    renderPreUploadPreviews();
  });

  $("#uploadForm").on("submit", function (e) {
    e.preventDefault();
    if (!state.selectedFiles.length) {
      showAlert("Please select at least one image file (JPG, JPEG, PNG, BMP).", "warning");
      return;
    }

    const formData = new FormData();
    state.selectedFiles.forEach(function (f) {
      formData.append("files", f);
    });
    formData.append("category", $("#uploadCategory").val());
    $(".upload-tag-chk:checked").each(function () {
      formData.append("tags", $(this).val());
    });
    formData.append("notes", $("#uploadNotes").val());
    formData.append("actual_plate", $("#uploadActualPlate").val());

    const $btn = $("#btnUploadSubmit").prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1"></span>Uploading...');

    $.ajax({
      url: "/api/images/upload",
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (res) {
        const okCount = (res.uploaded || []).length;
        const errCount = (res.errors || []).length;
        if (okCount) {
          showAlert(`Uploaded ${okCount} image(s) successfully.`, "success");
        }
        if (errCount) {
          const errs = res.errors.map(function (x) { return `${x.filename}: ${x.error}`; }).join(" | ");
          showAlert("Some files were rejected: " + errs, "warning");
        }
        $("#btnClearPreview").trigger("click");
        loadImages();
      },
      error: function (xhr) {
        const msg = (xhr.responseJSON && (xhr.responseJSON.error || (xhr.responseJSON.errors && xhr.responseJSON.errors[0].error))) || "Upload failed.";
        showAlert(msg, "danger");
      },
      complete: function () {
        $btn.prop("disabled", false).html('<i class="bi bi-cloud-upload me-1"></i>Upload Selected Images');
      },
    });
  });

  function loadImages() {
    $.getJSON("/api/images", function (res) {
      state.images = res.images || [];
      renderUploadedLibrary();
      renderTestingImagesTable();
    });
  }

  function renderUploadedLibrary() {
    const $grid = $("#uploadedLibraryGrid").empty();
    if (!state.images.length) {
      $grid.html('<div class="col-12 text-center text-muted py-3">No uploaded images yet.</div>');
      return;
    }
    state.images.forEach(function (img) {
      const tagsHtml = (img.tags || []).map(function (t) { return `<span class="tag-pill">${escapeHtml(t)}</span>`; }).join("");
      $grid.append(`
        <div class="col-6 col-md-4">
          <div class="border rounded p-2 h-100 d-flex flex-column justify-content-between bg-white">
            <div>
              <img src="${escapeHtml(img.image_url)}" class="thumb-img mb-2" alt="${escapeHtml(img.original_filename)}" />
              <div class="small fw-semibold text-truncate" title="${escapeHtml(img.original_filename)}">${escapeHtml(img.original_filename)}</div>
              <div class="small text-muted">${formatBytes(img.file_size_bytes)} &bull; ${img.width}&times;${img.height}</div>
              <div class="small text-primary fw-semibold mt-1">${escapeHtml(img.category)}</div>
              <div class="mt-1">${tagsHtml}</div>
            </div>
            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
              <span class="small text-muted">${img.actual_plate ? "Plate: <strong>" + escapeHtml(img.actual_plate) + "</strong>" : "No actual plate"}</span>
              <button class="btn btn-sm btn-outline-danger py-0 px-2 btn-delete-image" data-id="${escapeHtml(img.id)}" title="Delete image">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          </div>
        </div>
      `);
    });
  }

  $(document).on("click", ".btn-delete-image", function () {
    const id = $(this).data("id");
    $.ajax({
      url: "/api/images/" + encodeURIComponent(id),
      type: "DELETE",
      success: function () {
        showAlert("Image removed.", "info");
        loadImages();
      },
    });
  });

  // ------------------------------------------------------------------
  // 3. Recognition Testing
  // ------------------------------------------------------------------
  function renderTestingImagesTable() {
    const $body = $("#testingImagesBody").empty();
    if (!state.images.length) {
      $body.html('<tr><td colspan="5" class="text-center text-muted py-4">No uploaded images available. Upload images first.</td></tr>');
      return;
    }
    state.images.forEach(function (img) {
      const tagsHtml = (img.tags || []).map(function (t) { return `<span class="tag-pill">${escapeHtml(t)}</span>`; }).join("");
      $body.append(`
        <tr>
          <td><input type="checkbox" class="form-check-input chk-test-image" value="${escapeHtml(img.id)}" checked /></td>
          <td><img src="${escapeHtml(img.image_url)}" class="table-thumb" alt="Vehicle" /></td>
          <td>
            <div class="fw-semibold small">${escapeHtml(img.original_filename)}</div>
            <div class="text-muted small">${formatBytes(img.file_size_bytes)} &bull; ${img.width}&times;${img.height}</div>
          </td>
          <td>
            <div class="small fw-semibold text-primary">${escapeHtml(img.category)}</div>
            <div>${tagsHtml}</div>
            ${img.notes ? `<div class="small text-muted fst-italic mt-1">${escapeHtml(img.notes)}</div>` : ""}
          </td>
          <td>
            <input type="text" class="form-control form-control-sm text-uppercase actual-plate-input"
                   data-id="${escapeHtml(img.id)}"
                   value="${escapeHtml(img.actual_plate || "")}"
                   placeholder="e.g., T 123 ABC" />
          </td>
        </tr>
      `);
    });
  }

  $("#chkMasterImages").on("change", function () {
    $(".chk-test-image").prop("checked", $(this).is(":checked"));
  });

  $("#btnSelectAllImages").on("click", function () {
    $(".chk-test-image").prop("checked", true);
    $("#chkMasterImages").prop("checked", true);
  });

  $("#btnRunSelected").on("click", function () {
    const imageIds = [];
    const actualPlates = {};
    $(".chk-test-image:checked").each(function () {
      const id = $(this).val();
      imageIds.push(id);
      actualPlates[id] = $(`.actual-plate-input[data-id="${id}"]`).val() || "";
    });

    if (!imageIds.length) {
      showAlert("Select at least one image to run recognition.", "warning");
      return;
    }

    const $btn = $(this).prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1"></span>Running PaddleOCR...');

    $.ajax({
      url: "/api/recognize",
      type: "POST",
      contentType: "application/json",
      data: JSON.stringify({
        image_ids: imageIds,
        top_n: parseInt($("#testTopN").val(), 10) || 5,
        actual_plates: actualPlates,
      }),
      success: function (res) {
        renderLatestRunResults(res.processed || [], res.errors || []);
        loadStats();
        if ((res.processed || []).length) {
          showAlert(`Processed ${res.processed.length} image(s) with PaddleOCR (RapidOCR).`, "success");
        }
        if ((res.errors || []).length) {
          showAlert(`${res.errors.length} image(s) encountered recognition errors.`, "danger");
        }
      },
      error: function (xhr) {
        const data = xhr.responseJSON || {};
        showAlert(data.error || "Recognition failed. Check System Diagnostics.", "danger");
        if (data.diagnostics) {
          updateGlobalEngineBanner(data.diagnostics);
        }
      },
      complete: function () {
        $btn.prop("disabled", false).html('<i class="bi bi-play-fill me-1"></i>Run Recognition');
      },
    });
  });

  function renderLatestRunResults(processed, errors) {
    const $sec = $("#latestRunSection").removeClass("d-none");
    const $cards = $("#latestRunCards").empty();

    errors.forEach(function (err) {
      $cards.append(`
        <div class="col-12">
          <div class="alert alert-danger mb-0">
            <strong>${escapeHtml(err.filename || err.image_id)}:</strong> ${escapeHtml(err.error)}
          </div>
        </div>
      `);
    });

    processed.forEach(function (r) {
      const cands = (r.candidates || [])
        .map(function (c, i) {
          return `<li class="list-group-item d-flex justify-content-between py-1 small">
            <span>#${i + 1} <strong class="font-monospace">${escapeHtml(c.plate)}</strong></span>
            <span class="text-muted">${c.confidence !== null && c.confidence !== undefined ? c.confidence + "%" : "N/A"}</span>
          </li>`;
        })
        .join("");

      $cards.append(`
        <div class="col-md-6">
          <div class="card sp-card h-100">
            <div class="card-body">
              <div class="row g-3">
                <div class="col-sm-5">
                  <img src="${escapeHtml(r.image_url)}" class="img-fluid rounded border" alt="Vehicle" />
                  <div class="small text-muted mt-1 text-truncate">${escapeHtml(r.original_filename)}</div>
                </div>
                <div class="col-sm-7">
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                      ${statusBadgeHtml(r.result_status)}
                      <span class="badge bg-secondary-subtle text-dark ms-1">${escapeHtml(r.engine_name || "openalpr")}</span>
                    </div>
                    <span class="small text-muted"><i class="bi bi-clock me-1"></i>${r.processing_time_ms ?? "-"} ms</span>
                  </div>
                  <div class="mb-2">
                    <div class="small text-muted">Recognized Plate (Raw):</div>
                    ${plateBadgeHtml(r.recognized_plate, "No Plate Detected")}
                    <span class="ms-2 small fw-semibold text-primary">
                      ${r.confidence !== null && r.confidence !== undefined ? r.confidence + "% conf." : ""}
                    </span>
                  </div>
                  <div class="mb-2">
                    <div class="small text-muted">Actual Plate:</div>
                    <div class="input-group input-group-sm">
                      <input type="text" class="form-control text-uppercase inline-verify-input" data-result-id="${escapeHtml(r.id)}" value="${escapeHtml(r.actual_plate || "")}" placeholder="Enter actual plate" />
                      <button class="btn btn-outline-sky btn-inline-verify" data-result-id="${escapeHtml(r.id)}">Verify</button>
                    </div>
                  </div>
                  <div class="small fw-semibold text-muted mb-1">Top Candidates:</div>
                  <ul class="list-group list-group-flush border rounded">
                    ${cands || '<li class="list-group-item small text-muted py-1">None returned</li>'}
                  </ul>
                </div>
              </div>
            </div>
          </div>
        </div>
      `);
    });
  }

  $(document).on("click", ".btn-inline-verify", function () {
    const resultId = $(this).data("result-id");
    const actualPlate = $(`.inline-verify-input[data-result-id="${resultId}"]`).val() || "";
    $.ajax({
      url: "/api/results/" + encodeURIComponent(resultId) + "/verify",
      type: "PATCH",
      contentType: "application/json",
      data: JSON.stringify({ actual_plate: actualPlate }),
      success: function (res) {
        showAlert(`Verification updated: ${res.result.result_status}`, "success");
        loadStats();
        loadResults();
      },
      error: function () {
        showAlert("Failed to update verification.", "danger");
      },
    });
  });

  // ------------------------------------------------------------------
  // 4. Test History & Exports
  // ------------------------------------------------------------------
  function loadResults() {
    const status = $("#filterStatus").val() || "ALL";
    const category = $("#filterCategory").val() || "ALL";
    $.getJSON("/api/results", { status: status, category: category }, function (res) {
      state.results = res.results || [];
      $("#historyCountLabel").text(state.results.length + " record(s)");
      const $body = $("#historyTableBody").empty();

      if (!state.results.length) {
        $body.html('<tr><td colspan="7" class="text-center text-muted py-4">No matching test results found.</td></tr>');
        return;
      }

      state.results.forEach(function (r) {
        $body.append(`
          <tr>
            <td>
              <div class="d-flex align-items-center gap-2">
                <img src="${escapeHtml(r.image_url)}" class="table-thumb btn-open-verify" data-id="${escapeHtml(r.id)}" alt="Vehicle" />
                <div>
                  <div class="small fw-semibold">${escapeHtml(r.original_filename)}</div>
                  <div class="small text-muted">${escapeHtml(r.category)} &bull; <code>${escapeHtml(r.engine_name || "openalpr")}:${escapeHtml((r.engine_config || {}).country || "eu")}</code></div>
                </div>
              </div>
            </td>
            <td>${r.actual_plate ? `<span class="font-monospace fw-bold">${escapeHtml(r.actual_plate)}</span>` : '<span class="text-muted small">Not entered</span>'}</td>
            <td>${plateBadgeHtml(r.recognized_plate, "Not Detected")}</td>
            <td>${r.confidence !== null && r.confidence !== undefined ? r.confidence + "%" : "<span class='text-muted'>-</span>"}</td>
            <td>${r.processing_time_ms !== null && r.processing_time_ms !== undefined ? r.processing_time_ms + " ms" : "-"}</td>
            <td>${statusBadgeHtml(r.result_status)}</td>
            <td class="text-end text-nowrap">
              <button class="btn btn-sm btn-outline-sky btn-open-verify" data-id="${escapeHtml(r.id)}"><i class="bi bi-pencil-square me-1"></i>Verify / Details</button>
              <button class="btn btn-sm btn-outline-danger btn-delete-result ms-1" data-id="${escapeHtml(r.id)}"><i class="bi bi-trash"></i></button>
            </td>
          </tr>
        `);
      });
    });
  }

  $("#filterStatus, #filterCategory").on("change", loadResults);

  $(document).on("click", ".btn-open-verify", function () {
    const id = $(this).data("id");
    const r = state.results.find(function (x) { return x.id === id; });
    if (!r) return;
    state.activeModalResultId = id;

    const comp = r.comparison || {};
    const candsHtml = (r.candidates || [])
      .map(function (c, idx) {
        return `<tr><td>#${idx + 1}</td><td class="font-monospace fw-bold">${escapeHtml(c.plate)}</td><td>${c.confidence ?? "N/A"}%</td></tr>`;
      })
      .join("");

    const confusionsHtml = (comp.character_confusions || [])
      .map(function (c) {
        if (c.type === "substitution") {
          return `<span class="badge bg-danger-subtle text-danger me-1">${escapeHtml(c.expected)} &rarr; ${escapeHtml(c.recognized)}${c.visually_similar ? " (similar)" : ""}</span>`;
        }
        return `<span class="badge bg-warning-subtle text-dark me-1">${escapeHtml(c.type)}: ${escapeHtml(c.expected || c.recognized)}</span>`;
      })
      .join("");

    $("#verifyModalBody").html(`
      <div class="row g-3">
        <div class="col-md-5">
          <img src="${escapeHtml(r.image_url)}" class="img-fluid rounded border mb-2" alt="Vehicle" />
          <div class="small text-muted"><strong>File:</strong> ${escapeHtml(r.original_filename)}</div>
          <div class="small text-muted"><strong>Category:</strong> ${escapeHtml(r.category)}</div>
          <div class="small text-muted"><strong>Engine / Config:</strong> ${escapeHtml(r.engine_name)} (<code>${escapeHtml((r.engine_config || {}).country || "eu")}</code>)</div>
          <div class="small text-muted"><strong>Processing Time:</strong> ${r.processing_time_ms ?? "-"} ms</div>
        </div>
        <div class="col-md-7">
          <div class="mb-2">${statusBadgeHtml(r.result_status)}</div>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Actual Plate Number (Manual Ground Truth)</label>
            <input type="text" class="form-control text-uppercase" id="modalActualPlate" value="${escapeHtml(r.actual_plate || "")}" placeholder="e.g., T 123 ABC" />
          </div>
          <div class="mb-3">
            <div class="small text-muted">Recognized Plate (Original Unmodified Output):</div>
            <div class="mt-1">${plateBadgeHtml(r.recognized_plate, "Not Detected")}</div>
            <div class="small text-muted mt-1">
              Normalized Comparison: <code>${escapeHtml(comp.actual_normalized || "-")}</code> vs <code>${escapeHtml(comp.recognized_normalized || "-")}</code>
              ${comp.similarity !== null && comp.similarity !== undefined ? ` &bull; Similarity: <strong>${(comp.similarity * 100).toFixed(1)}%</strong>` : ""}
            </div>
          </div>
          ${confusionsHtml ? `<div class="mb-3"><div class="small fw-semibold mb-1">Detected Character Differences:</div>${confusionsHtml}</div>` : ""}
          <div class="small fw-semibold mb-1">Top 5 Candidates</div>
          <table class="table table-sm table-bordered mb-0">
            <thead class="table-light"><tr><th>Rank</th><th>Plate</th><th>Confidence</th></tr></thead>
            <tbody>${candsHtml || '<tr><td colspan="3" class="text-center text-muted">No candidates returned</td></tr>'}</tbody>
          </table>
        </div>
      </div>
    `);

    verifyModalInstance.show();
  });

  $("#btnSaveVerification").on("click", function () {
    if (!state.activeModalResultId) return;
    const actualPlate = $("#modalActualPlate").val() || "";
    $.ajax({
      url: "/api/results/" + encodeURIComponent(state.activeModalResultId) + "/verify",
      type: "PATCH",
      contentType: "application/json",
      data: JSON.stringify({ actual_plate: actualPlate }),
      success: function (res) {
        verifyModalInstance.hide();
        showAlert(`Saved verification: ${res.result.result_status}`, "success");
        loadResults();
        loadStats();
      },
      error: function () {
        showAlert("Failed to save verification.", "danger");
      },
    });
  });

  $(document).on("click", ".btn-delete-result", function () {
    const id = $(this).data("id");
    $.ajax({
      url: "/api/results/" + encodeURIComponent(id),
      type: "DELETE",
      success: function () {
        loadResults();
        loadStats();
      },
    });
  });

  $("#btnClearHistory").on("click", function () {
    if (!confirm("Clear all recorded test results? Uploaded images will remain.")) return;
    $.ajax({
      url: "/api/results",
      type: "DELETE",
      success: function () {
        showAlert("Test history cleared.", "info");
        loadResults();
        loadStats();
      },
    });
  });

  $("#btnExportCsv").on("click", function () {
    const params = $.param({
      status: $("#filterStatus").val() || "ALL",
      category: $("#filterCategory").val() || "ALL",
    });
    window.location.href = "/api/export/csv?" + params;
  });

  $("#btnExportJson").on("click", function () {
    const params = $.param({
      status: $("#filterStatus").val() || "ALL",
      category: $("#filterCategory").val() || "ALL",
    });
    window.location.href = "/api/export/json?" + params;
  });

  // ------------------------------------------------------------------
  // 5. System Diagnostics
  // ------------------------------------------------------------------
  function loadDiagnostics() {
    $.getJSON("/api/diagnostics", function (diag) {
      state.diagnostics = diag;
      updateGlobalEngineBanner(diag);

      const $summary = $("#diagSummaryBanner");
      if (diag.ready) {
        $summary
          .removeClass("alert-secondary alert-danger alert-warning")
          .addClass("alert-success")
          .html(`<i class="bi bi-check-circle-fill me-2"></i><strong>PaddleOCR Ready:</strong> All system checks passed (${escapeHtml(diag.version || "rapidocr-onnxruntime")}) &bull; ${escapeHtml(diag.license || "Apache-2.0")}.`);
      } else {
        $summary
          .removeClass("alert-secondary alert-success alert-warning")
          .addClass("alert-danger")
          .html(`<i class="bi bi-x-circle-fill me-2"></i><strong>PaddleOCR Unavailable:</strong> Resolve the failed checks below before running recognition tests.`);
      }

      const $checks = $("#diagChecksContainer").empty();
      (diag.checks || []).forEach(function (chk) {
        const pass = !!chk.passed;
        $checks.append(`
          <div class="diag-check-item ${pass ? "diag-check-pass" : "diag-check-fail"}">
            <div class="d-flex justify-content-between align-items-center">
              <div class="fw-bold">
                <i class="bi ${pass ? "bi-check-circle-fill text-success" : "bi-x-circle-fill text-danger"} me-2"></i>
                ${escapeHtml(chk.label)}
              </div>
              <span class="badge ${pass ? "bg-success" : "bg-danger"}">${pass ? "PASS" : "FAIL"}</span>
            </div>
            <div class="small text-muted mt-1">${escapeHtml(chk.message)}</div>
          </div>
        `);
      });

      if (diag.installation_instructions) {
        $("#diagInstallCard").removeClass("d-none");
        $("#diagInstallSummary").text(diag.installation_instructions.summary || "");
        const $steps = $("#diagInstallSteps").empty();
        (diag.installation_instructions.steps || []).forEach(function (step) {
          $steps.append(`<li>${escapeHtml(step)}</li>`);
        });
      } else {
        $("#diagInstallCard").addClass("d-none");
      }

      if (diag.sample_image) {
        $("#sampleImagePreviewBox").html(`
          <img src="${escapeHtml(diag.sample_image.url)}" class="img-fluid rounded border mb-2" style="max-height:200px;" alt="Sample plate" />
          <div class="small text-muted">Sample file: <code>${escapeHtml(diag.sample_image.filename)}</code></div>
        `);
      } else {
        $("#sampleImagePreviewBox").html('<div class="alert alert-warning small mb-0">No sample image found in <code>data/samples/</code>.</div>');
      }
    });
  }

  $("#btnRerunDiag").on("click", loadDiagnostics);

  $("#btnTestSample").on("click", function () {
    const $btn = $(this).prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1"></span>Testing...');
    const $out = $("#sampleTestResultBox").html('<div class="text-muted">Running PaddleOCR (RapidOCR ONNX) on sample image...</div>');

    $.ajax({
      url: "/api/diagnostics/test-sample",
      type: "POST",
      contentType: "application/json",
      data: JSON.stringify({}),
      success: function (res) {
        const rec = res.recognition || {};
        const cands = (rec.candidates || [])
          .map(function (c, i) { return `<li>#${i + 1} <code>${escapeHtml(c.plate)}</code> (${c.confidence ?? "N/A"}%)</li>`; })
          .join("");
        $out.html(`
          <div class="alert alert-success py-2 mb-2">
            <strong>PaddleOCR Execution Succeeded!</strong><br/>
            Detected: <strong>${rec.detected ? "Yes" : "No"}</strong> &bull;
            Plate: <strong>${escapeHtml(rec.recognized_plate || "None")}</strong> &bull;
            Confidence: <strong>${rec.confidence !== null && rec.confidence !== undefined ? rec.confidence + "%" : "N/A"}</strong> &bull;
            Time: <strong>${rec.processing_time_ms ?? "-"} ms</strong>
          </div>
          ${cands ? `<div class="small fw-semibold">Top Candidates:</div><ul class="small mb-0">${cands}</ul>` : ""}
        `);
      },
      error: function (xhr) {
        const data = xhr.responseJSON || {};
        const err = (data.recognition && data.recognition.error) || data.error || "Sample test failed.";
        $out.html(`<div class="alert alert-danger py-2 mb-0"><strong>Engine Error:</strong> ${escapeHtml(err)}</div>`);
      },
      complete: function () {
        $btn.prop("disabled", false).html('<i class="bi bi-play-circle me-1"></i>Run Sample Image Test');
      },
    });
  });

  // ------------------------------------------------------------------
  // 6. Settings
  // ------------------------------------------------------------------
  function loadSettings() {
    $.getJSON("/api/settings", function (res) {
      state.settings = res.settings;
      const ocr = (res.settings && res.settings.paddleocr) || {};
      $("#settingMode").val(ocr.mode || "tz");
      $("#settingTopN").val(ocr.top_n || 5);
      $("#settingMinConf").val(ocr.min_confidence || 80);
    });
  }

  $("#settingsForm").on("submit", function (e) {
    e.preventDefault();
    const payload = {
      paddleocr: {
        mode: $("#settingMode").val(),
        top_n: parseInt($("#settingTopN").val(), 10) || 5,
        min_confidence: parseInt($("#settingMinConf").val(), 10) || 80,
      },
    };
    $.ajax({
      url: "/api/settings",
      type: "POST",
      contentType: "application/json",
      data: JSON.stringify(payload),
      success: function (res) {
        showAlert("Settings saved to config.json.", "success");
        if (res.diagnostics) {
          updateGlobalEngineBanner(res.diagnostics);
        }
      },
      error: function (xhr) {
        const msg = (xhr.responseJSON && xhr.responseJSON.error) || "Failed to save settings.";
        showAlert(msg, "danger");
      },
    });
  });

  // ------------------------------------------------------------------
  // Live Camera Auto-Scan (WebRTC + PaddleOCR / OpenALPR)
  // ------------------------------------------------------------------
  const camState = {
    stream: null,
    autoScan: false,
    timerId: null,
    inFlight: false,
    lastSavedNorm: "",
    lastSavedAt: 0,
    sessionLog: [],
  };

  function playBeep() {
    if (!$("#chkScanBeep").is(":checked")) return;
    try {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      const ctx = new AudioCtx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = "sine";
      osc.frequency.value = 880;
      gain.gain.value = 0.08;
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.12);
    } catch (e) {
      // Ignore audio autoplay restrictions
    }
  }

  function refreshCameraDevices() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    navigator.mediaDevices.enumerateDevices().then(function (devices) {
      const cams = devices.filter(function (d) { return d.kind === "videoinput"; });
      const $sel = $("#cameraDeviceSelect");
      const current = $sel.val();
      $sel.empty();
      if (!cams.length) {
        $sel.append('<option value="">No camera detected</option>');
        return;
      }
      cams.forEach(function (cam, idx) {
        $sel.append(`<option value="${escapeHtml(cam.deviceId)}">${escapeHtml(cam.label || ("Camera " + (idx + 1)))}</option>`);
      });
      if (current) $sel.val(current);
    }).catch(function () {});
  }

  function setCameraHud(text, badgeClass) {
    $("#cameraHudStatus")
      .removeClass("bg-secondary bg-info bg-success bg-warning bg-danger text-dark")
      .addClass(badgeClass)
      .text(text);
  }

  function startCamera() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      showAlert("Camera API is not available in this browser. Open via http://127.0.0.1:8085 in Chrome or Edge.", "danger");
      return;
    }

    stopCamera();

    const deviceId = $("#cameraDeviceSelect").val();
    const videoConstraints = deviceId
      ? { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
      : { facingMode: { ideal: "environment" }, width: { ideal: 1280 }, height: { ideal: 720 } };

    setCameraHud("Starting camera...", "bg-warning text-dark");

    navigator.mediaDevices
      .getUserMedia({ video: videoConstraints, audio: false })
      .then(function (stream) {
        camState.stream = stream;
        const videoEl = document.getElementById("cameraVideo");
        videoEl.srcObject = stream;
        videoEl.play();

        $("#cameraPlaceholder").addClass("d-none");
        $("#cameraOverlay").removeClass("d-none");
        $("#btnStartCamera").addClass("d-none");
        $("#btnStopCamera, #btnToggleAutoScan, #btnScanNow").removeClass("d-none");

        refreshCameraDevices();
        startAutoScan();
      })
      .catch(function (err) {
        setCameraHud("Camera Error", "bg-danger");
        showAlert("Could not access camera: " + (err.message || err.name), "danger");
      });
  }

  function stopCamera() {
    pauseAutoScan();
    if (camState.stream) {
      camState.stream.getTracks().forEach(function (t) { t.stop(); });
      camState.stream = null;
    }
    const videoEl = document.getElementById("cameraVideo");
    if (videoEl) videoEl.srcObject = null;

    $("#cameraPlaceholder").removeClass("d-none");
    $("#cameraOverlay").addClass("d-none");
    $("#cameraFocusBox").removeClass("scanning locked");
    $("#btnStartCamera").removeClass("d-none");
    $("#btnStopCamera, #btnToggleAutoScan, #btnScanNow").addClass("d-none");
    setCameraHud("Camera Off", "bg-secondary");
  }

  function startAutoScan() {
    if (!camState.stream) return;
    camState.autoScan = true;
    $("#cameraFocusBox").addClass("scanning").removeClass("locked");
    $("#btnToggleAutoScan").html('<i class="bi bi-pause-circle me-1"></i>Pause Auto-Scan');
    setCameraHud("Auto-Scanning...", "bg-info text-dark");
    scheduleNextScan();
  }

  function pauseAutoScan() {
    camState.autoScan = false;
    if (camState.timerId) {
      clearTimeout(camState.timerId);
      camState.timerId = null;
    }
    $("#cameraFocusBox").removeClass("scanning");
    $("#btnToggleAutoScan").html('<i class="bi bi-play-circle me-1"></i>Resume Auto-Scan');
    if (camState.stream) {
      setCameraHud("Camera Active (Paused)", "bg-secondary");
    }
  }

  function scheduleNextScan() {
    if (!camState.autoScan || !camState.stream) return;
    if (camState.timerId) clearTimeout(camState.timerId);
    const intervalMs = parseInt($("#cameraIntervalSelect").val(), 10) || 1500;
    camState.timerId = setTimeout(function () {
      captureAndScan(false);
    }, intervalMs);
  }

  function renderSessionLog() {
    const $list = $("#liveSessionLog").empty();
    if (!camState.sessionLog.length) {
      $list.html('<li class="list-group-item text-center text-muted small py-3">No plates auto-scanned in this session yet.</li>');
      return;
    }
    camState.sessionLog.slice(0, 10).forEach(function (entry) {
      $list.append(`
        <li class="list-group-item d-flex justify-content-between align-items-center py-2">
          <div>
            <span class="plate-badge" style="font-size:0.9rem;padding:0.15rem 0.5rem;">${escapeHtml(entry.plate)}</span>
            <span class="small text-muted ms-2">${entry.confidence ?? "-"}% &bull; ${entry.timeMs} ms</span>
          </div>
          <div class="text-end">
            <span class="badge ${entry.saved ? "bg-success-subtle text-success" : "bg-light text-muted"}">${entry.saved ? "Saved" : "Live"}</span>
            <div class="small text-muted" style="font-size:0.7rem;">${escapeHtml(entry.timestamp)}</div>
          </div>
        </li>
      `);
    });
  }

  function captureAndScan(isManual) {
    if (!camState.stream || camState.inFlight) return;
    const video = document.getElementById("cameraVideo");
    if (!video || !video.videoWidth || !video.videoHeight) {
      if (camState.autoScan) scheduleNextScan();
      return;
    }

    const canvas = document.getElementById("cameraCanvas");
    const cropToBox = $("#chkCropToBox").is(":checked");
    const vw = video.videoWidth;
    const vh = video.videoHeight;

    let sx = 0, sy = 0, sw = vw, sh = vh;
    if (cropToBox) {
      // Matches the centered 68% x 52% focus box overlay
      sw = Math.round(vw * 0.68);
      sh = Math.round(vh * 0.52);
      sx = Math.round((vw - sw) / 2);
      sy = Math.round((vh - sh) / 2);
    }

    // Cap width to 960px for fast local OCR
    const scale = sw > 960 ? 960 / sw : 1;
    canvas.width = Math.round(sw * scale);
    canvas.height = Math.round(sh * scale);
    const ctx = canvas.getContext("2d");
    ctx.drawImage(video, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);

    camState.inFlight = true;
    setCameraHud("Scanning plate...", "bg-info text-dark");

    canvas.toBlob(
      function (blob) {
        if (!blob) {
          camState.inFlight = false;
          if (camState.autoScan) scheduleNextScan();
          return;
        }

        const autoSaveChecked = $("#chkAutoSaveHistory").is(":checked");
        const minConf = parseFloat($("#cameraMinConfSelect").val()) || 80;
        const formData = new FormData();
        formData.append("frame", blob, "camera_scan_" + Date.now() + ".jpg");
        formData.append("category", $("#cameraCategorySelect").val() || "Private cars");
        formData.append("actual_plate", $("#cameraActualPlate").val() || "");
        // First pass: check detection; if manual or autoSave enabled, we decide below
        formData.append("save_to_history", isManual && autoSaveChecked ? "true" : "false");

        $.ajax({
          url: "/api/camera/scan",
          type: "POST",
          data: formData,
          processData: false,
          contentType: false,
          success: function (res) {
            const rec = res.recognition || {};
            const comp = res.comparison || {};
            $("#cameraScanTime").text((rec.processing_time_ms ?? "-") + " ms");

            const conf = rec.confidence !== null && rec.confidence !== undefined ? Number(rec.confidence) : 0;
            const normPlate = (comp.recognized_normalized || "").trim();

            if (rec.detected && rec.recognized_plate && conf >= minConf) {
              $("#livePlateDisplay").html(
                `<span class="plate-badge plate-badge-lg">${escapeHtml(rec.recognized_plate)}</span>`
              );
              $("#livePlateMeta").html(
                `Confidence: <strong>${conf.toFixed(2)}%</strong> &bull; Engine: <code>${escapeHtml(rec.engine_name)}</code>` +
                (comp.status && comp.status !== "UNVERIFIED" ? ` &bull; ${statusBadgeHtml(comp.status)}` : "")
              );

              const $cands = $("#liveCandidatesList").empty();
              (rec.candidates || []).forEach(function (c, i) {
                $cands.append(`<li class="list-group-item d-flex justify-content-between py-1 small"><span>#${i + 1} <strong class="font-monospace">${escapeHtml(c.plate)}</strong></span><span class="text-muted">${c.confidence ?? "-"}%</span></li>`);
              });
              $("#liveCandidatesBox").toggleClass("d-none", !(rec.candidates || []).length);

              $("#cameraFocusBox").addClass("locked");
              setCameraHud("Detected: " + rec.recognized_plate, "bg-success");
              setTimeout(function () {
                $("#cameraFocusBox").removeClass("locked");
              }, 900);

              // Cooldown (10s per unique plate) so a parked car is saved once, not spammed
              const now = Date.now();
              const isNewOrCooledDown = normPlate !== camState.lastSavedNorm || (now - camState.lastSavedAt) > 10000;

              if (isNewOrCooledDown) {
                playBeep();
                camState.lastSavedNorm = normPlate;
                camState.lastSavedAt = now;

                if (autoSaveChecked && !isManual) {
                  // Save confirmed frame to Test History cleanly
                  const saveForm = new FormData();
                  saveForm.append("frame", blob, "autoscan_" + normPlate + "_" + now + ".jpg");
                  saveForm.append("category", $("#cameraCategorySelect").val() || "Private cars");
                  saveForm.append("actual_plate", $("#cameraActualPlate").val() || "");
                  saveForm.append("save_to_history", "true");
                  $.ajax({
                    url: "/api/camera/scan",
                    type: "POST",
                    data: saveForm,
                    processData: false,
                    contentType: false,
                    success: function () {
                      loadStats();
                    },
                  });
                } else if (res.saved_result) {
                  loadStats();
                }

                camState.sessionLog.unshift({
                  plate: rec.recognized_plate,
                  confidence: conf.toFixed(1),
                  timeMs: rec.processing_time_ms ?? "-",
                  saved: autoSaveChecked,
                  timestamp: new Date().toLocaleTimeString(),
                });
                renderSessionLog();
              }
            } else {
              if (camState.autoScan) {
                setCameraHud("Auto-Scanning...", "bg-info text-dark");
              } else {
                setCameraHud("No Plate Detected", "bg-warning text-dark");
              }
              if (isManual) {
                $("#livePlateDisplay").html('<span class="plate-badge plate-badge-empty plate-badge-lg">No Plate Detected</span>');
                $("#livePlateMeta").text("Align the number plate clearly inside the focus box and try again.");
                $("#liveCandidatesBox").addClass("d-none");
              }
            }
          },
          error: function (xhr) {
            const msg = (xhr.responseJSON && xhr.responseJSON.error) || "Scan failed.";
            setCameraHud("Scan Error", "bg-danger");
            if (isManual) showAlert(msg, "danger");
          },
          complete: function () {
            camState.inFlight = false;
            if (camState.autoScan) scheduleNextScan();
          },
        });
      },
      "image/jpeg",
      0.88
    );
  }

  $("#btnStartCamera").on("click", startCamera);
  $("#btnStopCamera").on("click", stopCamera);
  $("#btnToggleAutoScan").on("click", function () {
    if (camState.autoScan) pauseAutoScan();
    else startAutoScan();
  });
  $("#btnScanNow").on("click", function () {
    captureAndScan(true);
  });
  $("#cameraDeviceSelect").on("change", function () {
    if (camState.stream) startCamera();
  });

  // ------------------------------------------------------------------
  // Boot
  // ------------------------------------------------------------------
  $(function () {
    verifyModalInstance = new bootstrap.Modal(document.getElementById("verifyModal"));
    loadMeta();
    loadDiagnostics();
    loadStats();
    loadImages();
    loadSettings();
  });
})(jQuery);

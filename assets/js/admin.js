(function ($) {
    'use strict';

    /*
     * The localized settings object is only printed by
     * Admin::enqueue_admin_assets(), and this script is also enqueued from the
     * admin bar and the front end of the site. Reading it through a safe
     * accessor keeps a missing localization from aborting every handler below.
     * It must not be named fastLayerAdmin locally: a var declaration is
     * hoisted, so the typeof guard above would then read the hoisted but still
     * unassigned local instead of the global.
     */
    var settings = (typeof fastLayerAdmin !== 'undefined' && fastLayerAdmin) ? fastLayerAdmin : {};

    $(document).ready(function () {
        if (window.location.hash === '#wpfl-safe-mode-control') {
            var $safeModeControl = $('#wpfl-safe-mode-control');
            var $moreOptions = $safeModeControl.closest('details.wpfl-advanced');
            if ($moreOptions.length) {
                $moreOptions.prop('open', true);
            }
            if ($safeModeControl.length) {
                window.setTimeout(function () {
                    $safeModeControl[0].scrollIntoView({ block: 'center' });
                    $safeModeControl.find('input[type="checkbox"]').trigger('focus');
                }, 50);
            }
        }

        var $reviewNotice = $('#fastlayer-review-notice');
        if ($reviewNotice.length) {
          var $reviewForm = $reviewNotice.find('form');
          var reviewAjaxUrl = $reviewForm.attr('data-wpfl-review-ajax');
          if (reviewAjaxUrl) {
            var saveReviewChoice = function (choice) {
              $.post(reviewAjaxUrl, {
                action: 'fastlayer_review_notice',
                fastlayer_review_nonce: $reviewForm.find('[name="fastlayer_review_nonce"]').val(),
                choice: choice
              }).done(function (result) {
                if (result && result.success) {
                  $reviewNotice.remove();
                }
              });
            };

            $reviewForm.find('[data-wpfl-review-fallback]').hide();
            $reviewForm.find('[data-wpfl-review-link]').prop('hidden', false).on('click', function () {
              saveReviewChoice('review');
            });
            $reviewForm.on('submit', function (event) {
              var submitter = event.originalEvent && event.originalEvent.submitter;
              if (submitter && submitter.name === 'choice') {
                event.preventDefault();
                saveReviewChoice(submitter.value);
              }
            });
            $reviewNotice.on('click', '.notice-dismiss', function () {
              saveReviewChoice('later');
            });
          }
        }

        $(document).on('click', '.fastlayer_dismiss_nginx_notice', function (event) {
            event.preventDefault();
            var $notice = $(this).closest('.notice');
            var nonce = $(this).data('nonce') || '';
            var url = (typeof ajaxurl !== 'undefined') ? ajaxurl : (settings.ajax_url || 'admin-ajax.php');
            if (nonce) {
                $.post(url, {
                    action: 'fastlayer_dismiss_nginx_webp_notice',
                    nonce: nonce
                });
            }
            $notice.slideUp(200, function () { $(this).remove(); });
        });

        $(document).on('click', '.wpfastlayer-notice[data-notice="fastlayer_nginx_webp"] .notice-dismiss', function () {
            var $notice = $(this).closest('.notice');
            var nonce = $notice.find('.fastlayer_dismiss_nginx_notice').data('nonce') || '';
            var url = (typeof ajaxurl !== 'undefined') ? ajaxurl : (settings.ajax_url || 'admin-ajax.php');
            if (nonce) {
                $.post(url, {
                    action: 'fastlayer_dismiss_nginx_webp_notice',
                    nonce: nonce
                });
            }
        });

        $(document).on('click', '.wpfl-copy-example-btn', function (event) {
            event.preventDefault();

            var $button = $(this);
            var textToCopy = $button.data('copy-text') || '';
            var defaultText = settings.copy_text || 'Copy Example';
            var copiedText = settings.copied_text || 'Copied';
            var failedText = settings.copy_failed_text || 'Copy failed';

            if (!textToCopy) {
                return;
            }

            var updateButtonText = function (text) {
                $button.text(text);
                window.setTimeout(function () {
                    $button.text(defaultText);
                }, 1500);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(textToCopy).then(function () {
                    updateButtonText(copiedText);
                }).catch(function () {
                    updateButtonText(failedText);
                });

                return;
            }

            var $tempInput = $('<input type="text" readonly>').val(textToCopy).appendTo('body');
            $tempInput[0].select();
            try {
                document.execCommand('copy');
                updateButtonText(copiedText);
            } catch (error) {
                updateButtonText(failedText);
            }
            $tempInput.remove();
        });

        var $imagekitPreview = $('#wpfl-imagekit-preview');
        if ($imagekitPreview.length) {
            var $endpointInput = $('#imagekit_endpoint');
            var $modeInput = $('#imagekit_origin_path_mode');
            var $previewOriginal = $('#wpfl-imagekit-preview-original');
            var $previewRewritten = $('#wpfl-imagekit-preview-rewritten');

            var uploadsPath = (settings.imagekit_uploads_path || '/wp-content/uploads').trim();
            uploadsPath = '/' + uploadsPath.replace(/^\/+|\/+$/g, '');

            var normalizeEndpoint = function (value) {
                var endpoint = (value || '').trim();
                if (!endpoint) {
                    return '';
                }
                if (!/^https?:\/\//i.test(endpoint)) {
                    endpoint = 'https://' + endpoint.replace(/^\/+/, '');
                }
                return endpoint.replace(/\/+$/, '');
            };

            var extractPath = function (urlValue) {
                var value = (urlValue || '').trim();
                if (!value) {
                    return '';
                }

                try {
                    var parsedUrl = new URL(value, window.location.origin);
                    return parsedUrl.pathname || '';
                } catch (error) {
                    var noProtocol = value.replace(/^https?:\/\/[^/]+/i, '');
                    return noProtocol.charAt(0) === '/' ? noProtocol : '/' + noProtocol;
                }
            };

            var normalizePath = function (pathValue) {
                var path = (pathValue || '').replace(/\/+/g, '/');
                return '/' + path.replace(/^\/+/, '');
            };

            var buildPreviewUrl = function () {
                var endpoint = normalizeEndpoint($endpointInput.val());
                if (!endpoint) {
                    return settings.imagekit_preview_missing_endpoint || '';
                }

                var mode = ($modeInput.val() || 'full_uploads_path').trim();
                var originalUrl = $imagekitPreview.data('original-url') || $previewOriginal.text() || '';
                var originalPath = normalizePath(extractPath(originalUrl));

                if (!originalPath || originalPath.indexOf(uploadsPath) !== 0) {
                    return settings.imagekit_preview_invalid || '';
                }

                var relativePath = originalPath.slice(uploadsPath.length).replace(/^\/+/, '');
                var rewrittenPath = mode === 'uploads_relative_path'
                    ? relativePath
                    : originalPath.replace(/^\/+/, '');

                if (!rewrittenPath) {
                    return settings.imagekit_preview_invalid || '';
                }

                return endpoint + '/' + rewrittenPath + '?tr=fm-auto,q-auto,w-400';
            };

            var renderPreview = function () {
                $previewRewritten.text(buildPreviewUrl());
            };

            $endpointInput.on('input change', renderPreview);
            $modeInput.on('change', renderPreview);
            renderPreview();
        }

        // High-risk confirmation removed: submit handlers no longer block or prompt.

        var $dbCleanupForm = $('#wpfl-db-cleanup-form');
        var $dbCleanupButton = $('#wpfl-db-cleanup-submit');
        var $dbCleanupFallbackInputs = $('.wpfl-db-cleanup-fallback');
        var $dbCleanupModal = $('#wpfl-db-cleanup-modal');
        var $dbCleanupModalTitle = $('#wpfl-db-cleanup-modal-title');
        var $dbCleanupModalStatus = $('#wpfl-db-cleanup-modal-status');
        var $dbCleanupModalProgress = $('.wpfl-db-cleanup-modal-progress');
        var $dbCleanupModalRows = $('.wpfl-db-cleanup-modal-rows-removed');
        var $dbCleanupModalResults = $('.wpfl-db-cleanup-modal-results');
        var $dbCleanupModalResultList = $('.wpfl-db-cleanup-modal-results ul');
        var $dbCleanupModalErrors = $('.wpfl-db-cleanup-modal-errors');
        var $dbCleanupModalClose = $('.wpfl-db-cleanup-modal-close');
        var $dbCleanupModalRetry = $('.wpfl-db-cleanup-modal-retry');
        var dbCleanupRunning = false;

        /*
         * The database cleanup toggles live in the settings form while the
         * cleanup form posts to admin-post.php, so the selection is mirrored
         * into hidden cleanup_items inputs. Keeping them in sync here also makes
         * the non JavaScript fallback submit the right selection.
         */
        $('.wpfl-db-cleanup-toggle').on('change', function () {
            var cleanupKey = $(this).attr('data-cleanup-key');
            if (!cleanupKey) {
                return;
            }

            $dbCleanupFallbackInputs
                .filter('[data-cleanup-key="' + cleanupKey + '"]')
                .val($(this).is(':checked') ? '1' : '0');
        });

        $('#wpfl-clean-all-toggle').on('change', function () {
            $('.wpfl-db-cleanup-toggle').prop('checked', $(this).is(':checked')).trigger('change');
        });

        if ($dbCleanupForm.length && $dbCleanupButton.length) {
            var defaultCleanupText = settings.db_cleanup_default || 'Clean Now';
            var processingCleanupText = settings.db_cleanup_processing || 'Cleaning...';
            var cleanupAjaxUrl = settings.ajax_url || '';
            var cleanupNonce = settings.db_cleanup_nonce || '';
            var cleanupAction = settings.db_cleanup_action || 'fastlayer_database_cleanup';
            var canUseAjax = !!cleanupAjaxUrl && !!cleanupNonce;

            var formatCleanupCount = function (value) {
                var numeric = parseInt(value, 10);
                if (isNaN(numeric) || numeric < 0) {
                    numeric = 0;
                }

                try {
                    return numeric.toLocaleString();
                } catch (error) {
                    return String(numeric);
                }
            };

            var setModalState = function (state) {
                if (!$dbCleanupModalProgress.length) {
                    return;
                }

                $dbCleanupModalProgress.attr('data-state', state);
            };

            var setModalStatus = function (text) {
                $dbCleanupModalStatus.text(text);
            };

            var openModal = function () {
                $dbCleanupModalTitle.text(settings.db_cleanup_modal_title || 'Database cleanup in progress');
                setModalStatus(settings.db_cleanup_modal_starting || 'Starting database cleanup...');
                setModalState('running');
                $dbCleanupModalRows.prop('hidden', true).text('');
                $dbCleanupModalResults.prop('hidden', true);
                $dbCleanupModalResultList.empty();
                $dbCleanupModalErrors.prop('hidden', true).empty();
                $dbCleanupModalClose.prop('hidden', true).attr('hidden', 'hidden').removeClass('is-success-done');
                $dbCleanupModalRetry.prop('hidden', true).attr('hidden', 'hidden');
                $dbCleanupModal.prop('hidden', false).addClass('is-open');
                $('body').addClass('wpfl-db-cleanup-modal-open');
            };

            var closeModal = function () {
                $dbCleanupModal.prop('hidden', true).removeClass('is-open');
                $('body').removeClass('wpfl-db-cleanup-modal-open');
            };

            var applyStatistics = function (statistics) {
                var counts = statistics && statistics.counts ? statistics.counts : {};
                var transients = statistics && statistics.transients ? statistics.transients : null;

                Object.keys(counts).forEach(function (cleanupKey) {
                    var $count = $('.wpfl-db-card[data-cleanup-key="' + cleanupKey + '"] .wpfl-db-count');
                    if (!$count.length) {
                        return;
                    }

                    $count.text(formatCleanupCount(counts[cleanupKey]));
                });

                if (!transients) {
                    return;
                }

                $('[data-transient-breakdown]').each(function () {
                    var template = $(this).attr('data-transient-breakdown') || '';
                    if (!template) {
                        return;
                    }

                    var text = template
                        .replace('%timeout%', formatCleanupCount(transients.timeout_rows))
                        .replace('%active%', formatCleanupCount(transients.active_runtime_rows))
                        .replace('%expired%', formatCleanupCount(transients.expired_timeout_rows))
                        .replace('%no_timeout%', formatCleanupCount(transients.runtime_no_timeout_rows))
                        .replace('%orphans%', formatCleanupCount(transients.orphan_timeout_rows));

                    $(this).text(text);
                });
            };

            var renderResultList = function (result) {
                var entries = result && result.stats ? result.stats : [];

                if (!$.isArray(entries) || !entries.length) {
                    $dbCleanupModalResults.prop('hidden', true);
                    return;
                }

                $dbCleanupModalResultList.empty();

                var activeEntries = entries.filter(function (entry) {
                    return entry && entry.label && Number(entry.count) > 0;
                });

                if (!activeEntries.length) {
                    var $emptyItem = $('<li class="wpfl-db-result-item wpfl-db-result-item--empty">');
                    $('<span class="wpfl-db-result-label">').text(settings.db_cleanup_modal_already_clean || 'Database is already clean — no removable rows found').appendTo($emptyItem);
                    $('<span class="wpfl-db-result-count">').text('0').appendTo($emptyItem);
                    $emptyItem.appendTo($dbCleanupModalResultList);
                } else {
                    activeEntries.forEach(function (entry) {
                        var $li = $('<li class="wpfl-db-result-item">');
                        $('<span class="wpfl-db-result-label">').text(entry.label).appendTo($li);
                        $('<span class="wpfl-db-result-count">').text(formatCleanupCount(entry.count)).appendTo($li);
                        $li.appendTo($dbCleanupModalResultList);
                    });
                }

                $dbCleanupModalResults.prop('hidden', false);
            };

            var renderErrors = function (message, errors) {
                var messages = [];

                if (message) {
                    messages.push(message);
                }

                if ($.isArray(errors)) {
                    errors.forEach(function (error) {
                        if (error) {
                            messages.push(error);
                        }
                    });
                }

                if (!messages.length) {
                    $dbCleanupModalErrors.prop('hidden', true).empty();
                    return;
                }

                $dbCleanupModalErrors.empty();

                messages.forEach(function (text) {
                    $('<p>').text(text).appendTo($dbCleanupModalErrors);
                });

                $dbCleanupModalErrors.prop('hidden', false);
            };

            var finishRunning = function () {
                dbCleanupRunning = false;
                $dbCleanupForm.data('processing', false);
                $dbCleanupButton.prop('disabled', false).removeClass('is-loading');
                $dbCleanupButton.find('.wpfl-db-cleanup-btn-text').text(defaultCleanupText);
            };

            var showSuccess = function (payload) {
                var data = payload && payload.data ? payload.data : {};
                var result = data.result || {};

                $dbCleanupModalTitle.text(settings.db_cleanup_modal_success_title || 'Database cleanup complete');
                setModalState('success');

                if (result.rows_removed !== undefined) {
                    $dbCleanupModalRows
                        .text((settings.db_cleanup_modal_rows_removed || 'Records removed: %s').replace('%s', formatCleanupCount(result.rows_removed)))
                        .prop('hidden', false);
                }

                renderResultList(result);
                setModalStatus(settings.db_cleanup_modal_stats_refreshed || 'All cleanup counters now reflect fresh database queries.');
                $dbCleanupModalClose.prop('hidden', false).removeAttr('hidden').addClass('is-success-done').text(settings.db_cleanup_modal_done || 'Done');
                $dbCleanupModalRetry.prop('hidden', true).attr('hidden', 'hidden');
                finishRunning();
            };

            var showError = function (payload, fallbackMessage) {
                var data = payload && payload.data ? payload.data : {};

                $dbCleanupModalTitle.text(settings.db_cleanup_modal_error_title || 'Database cleanup failed');
                setModalState('error');
                renderErrors(data.message || fallbackMessage, data.errors);
                setModalStatus(data.message || settings.db_cleanup_modal_error_title || 'Database cleanup failed');
                $dbCleanupModalClose.prop('hidden', false).removeAttr('hidden').removeClass('is-success-done').text(settings.db_cleanup_modal_close || 'Close');
                $dbCleanupModalRetry.prop('hidden', false).removeAttr('hidden');
                finishRunning();
            };

            var requestCleanup = function () {
                var $form = $dbCleanupForm;
                var selection = {};

                $('.wpfl-db-cleanup-toggle').each(function () {
                    var cleanupKey = $(this).attr('data-cleanup-key');
                    if (cleanupKey) {
                        selection[cleanupKey] = $(this).is(':checked') ? '1' : '0';
                    }
                });

                openModal();

                $.ajax({
                    url: cleanupAjaxUrl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: cleanupAction,
                        nonce: cleanupNonce,
                        cleanup_items: selection
                    }
                }).done(function (payload) {
                    var data = payload && payload.data ? payload.data : {};

                    if (payload && payload.success) {
                        if (data.statistics) {
                            applyStatistics(data.statistics);
                        }

                        showSuccess(payload);
                        return;
                    }

                    if (data.statistics) {
                        applyStatistics(data.statistics);
                    }

                    showError(payload, '');
                }).fail(function (xhr) {
                    var response = xhr && xhr.responseJSON ? xhr.responseJSON : null;

                    if (response && response.data && response.data.statistics) {
                        applyStatistics(response.data.statistics);
                    }

                    showError(response, '');
                });
            };

            $dbCleanupForm.on('submit', function (event) {
                if (!canUseAjax) {
                    /*
                     * Without the localized AJAX endpoint the server rendered
                     * fallback inputs are posted as a normal admin-post request
                     * so the cleanup still works without JavaScript.
                     */
                    $dbCleanupFallbackInputs.each(function () {
                        var cleanupKey = $(this).attr('data-cleanup-key');
                        var $toggle = $('.wpfl-db-cleanup-toggle[data-cleanup-key="' + cleanupKey + '"]');
                        $(this).val($toggle.length ? ($toggle.is(':checked') ? '1' : '0') : '0');
                    });

                    return;
                }

                event.preventDefault();

                if (dbCleanupRunning) {
                    return;
                }

                dbCleanupRunning = true;
                $dbCleanupForm.data('processing', true);
                $dbCleanupButton.prop('disabled', true).addClass('is-loading');
                $dbCleanupButton.find('.wpfl-db-cleanup-btn-text').text(processingCleanupText);

                setModalStatus(settings.db_cleanup_modal_running || 'Removing selected records and optimizing tables. Please keep this tab open.');
                requestCleanup();
            });

            $dbCleanupModalClose.on('click', function () {
                closeModal();
            });

            $dbCleanupModalRetry.on('click', function () {
                closeModal();
                $dbCleanupButton.trigger('click');
            });

            $dbCleanupModal.on('click', function (event) {
                if (event.target === this) {
                    closeModal();
                }
            });

            $(document).on('keydown', function (event) {
                if (event.key === 'Escape' && dbCleanupRunning === false && $dbCleanupModal.hasClass('is-open')) {
                    closeModal();
                }
            });
        }

        $(document).on('click', '.wp-fastlayer-clear-cache-action, .wp-fastlayer-preload-cache-action', function (event) {
            var $button = $(this);
            if ($button.data('wpfl-loading') === true) {
                event.preventDefault();
                return;
            }

            $button.data('wpfl-loading', true);
            $button.addClass('is-loading');
        });

        var $webpButton = $('#wp-fastlayer-bulk-webp-start');
        if ($webpButton.length) {
            initWebpBulkProgress($webpButton);
        }

        function initWebpBulkProgress($button) {
            var $pauseButton = $('#wp-fastlayer-bulk-webp-pause');
            var $cancelButton = $('#wp-fastlayer-bulk-webp-cancel');
            var $progressWrapper = $('#wpfl-webp-bulk-progress');
            var $progressBar = $('#wpfl-webp-bulk-bar');
            var $percentage = $('#wpfl-webp-progress-percentage');
            var $message = $('#wpfl-webp-bulk-message');
            var $batchProgress = $('#wpfl-webp-batch-progress');
            var $logArea = $('#wpfl-webp-bulk-log');
            var $summary = $('#wpfl-webp-bulk-summary');
            var $notice = $('#wpfl-webp-bulk-notice');
            var $statusBadge = $('#wpfl-webp-status-badge');
            var $spinner = $('#wpfl-webp-spinner');
            var $summaryBox = $('#wpfl-webp-summary-box');
            var $progressCount = $('#wpfl-webp-progress-count');
            var $summaryRefresh = $('#wpfl-webp-summary-refresh');
            var $summaryDescription = $('#wpfl-webp-summary-description');
            var $summaryTotal = $('#wpfl-webp-summary-total');
            var $summaryConverted = $('#wpfl-webp-summary-converted');
            var $summaryRemaining = $('#wpfl-webp-summary-remaining');
            var $summaryPercentage = $('#wpfl-webp-summary-percentage');
            var $summaryLastRun = $('#wpfl-webp-summary-last-run');
            var $summaryLastDuration = $('#wpfl-webp-summary-last-duration');
            var $summaryLastStatus = $('#wpfl-webp-summary-last-status');
            var $total = $('#wpfl-webp-total');
            var $processed = $('#wpfl-webp-processed');
            var $currentBatch = $('#wpfl-webp-current-batch');
            var $converted = $('#wpfl-webp-converted');
            var $failed = $('#wpfl-webp-failed');
            var $remaining = $('#wpfl-webp-remaining');
            var $eta = $('#wpfl-webp-eta');
            var $toggleLogsButton = $('#wpfl-webp-toggle-logs');

            var page = 1;
            var batchSize = parseInt($button.data('batch-size'), 10) || 20;
            var total = 0;
            var processed = 0;
            var converted = 0;
            var failed = 0;
            var activeRequest = null;
            var isCancelled = false;
            var isPaused = false;
            var detailedMode = false;
            var runStartedAt = 0;

            function formatTemplate(template, replacements) {
                var output = template || '';
                $.each(replacements, function (token, value) {
                    output = output.replace(new RegExp(token, 'g'), String(value));
                });
                return output;
            }

            function setStatus(type, label) {
                $statusBadge.removeClass('wpfl-webp-status-idle wpfl-webp-status-running wpfl-webp-status-paused wpfl-webp-status-completed wpfl-webp-status-error wpfl-webp-status-cancelled');
                $statusBadge.addClass('wpfl-webp-status-' + type).text(label);
            }

            function toggleSpinner(show) {
                $spinner.toggleClass('is-active', show);
            }

            function toggleCancelButton(show) {
                if (!$cancelButton.length) {
                    return;
                }

                if (show) {
                    $cancelButton.text(settings.bulk_cancel_text || 'Cancel Conversion').show();
                } else {
                    $cancelButton.hide();
                }
            }

            function setMessage(text) {
                $message.text(text);
            }

            function setSummary(remainingCount) {
                $summary.text(formatTemplate(
                    settings.bulk_summary_template || '%converted% converted, %failed% failed, %remaining% remaining.',
                    {
                        '%converted%': converted,
                        '%failed%': failed,
                        '%remaining%': remainingCount
                    }
                ));
            }

            function showNotice(type, text) {
                $notice.removeClass('wpfl-webp-notice-success wpfl-webp-notice-error wpfl-webp-notice-warning');
                $notice.addClass('wpfl-webp-notice-' + type).text(text).show();
            }

            function clearNotice() {
                $notice.hide().text('').removeClass('wpfl-webp-notice-success wpfl-webp-notice-error wpfl-webp-notice-warning');
            }

            function appendLog(message) {
                if (!detailedMode || !$logArea.length) {
                    return;
                }
                var $entry = $('<div class="wpfl-webp-bulk-log-entry"></div>').text(message);
                $logArea.append($entry);
                $logArea.show();
                $logArea.scrollTop($logArea.prop('scrollHeight'));
            }

            function setBatchProgress(page, processedInBatch, batchTotal, totalImages, overallProcessed) {
                if (!$batchProgress.length) {
                    return;
                }

                var batchCount = totalImages > 0 ? Math.ceil(totalImages / batchSize) : 0;
                var currentImage = overallProcessed > 0 ? overallProcessed : 0;
                var status = formatTemplate(
                    settings.bulk_status_template || 'Processing batch %page% of %count% - Converting image %current% of %total%',
                    {
                        '%page%': page,
                        '%count%': batchCount || page,
                        '%current%': currentImage,
                        '%total%': totalImages || batchTotal
                    }
                );

                $batchProgress.text(status);
                updateETA(totalImages, overallProcessed);
            }

            function updateETA(totalImages, overallProcessed) {
                if (!$eta.length) {
                    return;
                }

                if (!runStartedAt || overallProcessed <= 0 || !totalImages || totalImages <= overallProcessed) {
                    $eta.text(settings.bulk_eta_unavailable || 'ETA unavailable until conversion starts.');
                    return;
                }

                var elapsed = Math.max(1, Math.round((Date.now() - runStartedAt) / 1000));
                var remaining = Math.max(0, totalImages - overallProcessed);
                var avgPerImage = elapsed / overallProcessed;
                var remainingSeconds = Math.round(remaining * avgPerImage);
                $eta.text(formatTemplate(settings.bulk_eta_template || 'Estimated time remaining: %eta%', {
                    '%eta%': formatDuration(remainingSeconds)
                }));
            }

            function formatDuration(seconds) {
                seconds = Math.max(0, parseInt(seconds, 10) || 0);
                var hours = Math.floor(seconds / 3600);
                var minutes = Math.floor((seconds % 3600) / 60);
                var secs = seconds % 60;
                if (hours > 0) {
                    return hours + 'h ' + minutes + 'm';
                }
                if (minutes > 0) {
                    return minutes + 'm ' + secs + 's';
                }
                return secs + 's';
            }

            function togglePauseButton(show, paused) {
                if (!$pauseButton.length) {
                    return;
                }

                if (!show) {
                    $pauseButton.hide();
                    return;
                }

                $pauseButton.text(paused ? (settings.bulk_resume_text || 'Resume Conversion') : (settings.bulk_pause_text || 'Pause Conversion'));
                $pauseButton.show();
            }

            function toggleLogArea(show) {
                if (!$logArea.length) {
                    return;
                }
                if (show && detailedMode) {
                    $logArea.show();
                } else {
                    $logArea.hide();
                }
            }

            function setDetailedMode(show) {
                detailedMode = !!show;
                if (!$toggleLogsButton.length) {
                    return;
                }

                $toggleLogsButton.text(detailedMode ? (settings.bulk_hide_logs_text || 'Hide Detailed Logs') : (settings.bulk_view_logs_text || 'View Detailed Logs'));
                toggleLogArea(detailedMode);
                if (detailedMode && $logArea.children().length === 0) {
                    appendLog(settings.bulk_log_started || 'WebP conversion started. Processing batches in the background.');
                }
            }

            function updateSummaryBox(data, stateText) {
                if (!$summaryBox.length || !data) {
                    return;
                }

                $summaryBox.attr('data-total', data.total || 0);
                $summaryBox.attr('data-converted', data.converted || 0);
                $summaryBox.attr('data-remaining', data.remaining || 0);
                $summaryBox.attr('data-percentage', data.percentage || 0);
                $summaryBox.attr('data-last-run-at', data.last_run_at || '');
                $summaryBox.attr('data-last-run-duration', data.last_run_duration || '');
                $summaryBox.attr('data-last-run-status', data.last_run_status || '');

                $summaryTotal.text(data.total || 0);
                $summaryConverted.text(data.converted || 0);
                $summaryRemaining.text(data.remaining || 0);
                $summaryPercentage.text((data.percentage || 0) + '%');
                $summaryLastRun.text(data.last_run_at || '');
                $summaryLastDuration.text(data.last_run_duration || '');
                $summaryLastStatus.text(data.last_run_status || '');

                if ($summaryDescription.length) {
                    $summaryDescription.text(data.resume_message || formatTemplate(
                        settings.webp_summary_coverage || '%percent%% of eligible images already have WebP files.',
                        {
                            '%percent%': data.percentage || 0
                        }
                    ));
                }

                if ($summaryRefresh.length) {
                    $summaryRefresh.text(stateText || settings.webp_summary_updated || 'Conversion summary updated.');
                }
            }

            function fetchSummary(stateText) {
                if (!$summaryBox.length) {
                    return $.Deferred().resolve().promise();
                }

                if ($summaryRefresh.length) {
                    $summaryRefresh.text(settings.webp_summary_loading || 'Loading conversion summary...');
                }

                return $.post(
                    settings.ajax_url,
                    {
                        action: 'fastlayer_webp_summary',
                        nonce: settings.nonce
                    }
                ).done(function (response) {
                    if (!response || !response.success || !response.data) {
                        if ($summaryRefresh.length) {
                            $summaryRefresh.text(settings.webp_summary_error || 'Unable to load current conversion summary.');
                        }
                        return;
                    }

                    updateSummaryBox(response.data, stateText || settings.webp_summary_updated || 'Conversion summary updated.');
                }).fail(function () {
                    if ($summaryRefresh.length) {
                        $summaryRefresh.text(settings.webp_summary_error || 'Unable to load current conversion summary.');
                    }
                });
            }

            function saveLastRun(status) {
                var duration = runStartedAt ? Math.max(0, Math.round((Date.now() - runStartedAt) / 1000)) : 0;

                return $.post(
                    settings.ajax_url,
                    {
                        action: 'fastlayer_webp_last_run',
                        nonce: settings.nonce,
                        status: status,
                        duration: duration
                    }
                ).done(function (response) {
                    if (response && response.success && response.data) {
                        updateSummaryBox(response.data, settings.webp_summary_updated || 'Conversion summary updated.');
                    }
                });
            }

            function updateStats(serverData) {
                var remainingCount = !isNaN(serverData.remaining) ? serverData.remaining : Math.max(total - processed, 0);
                var percentValue = !isNaN(serverData.percentage) ? serverData.percentage : (total ? Math.min(100, Math.round((processed / total) * 100)) : 0);
                var currentBatchProcessed = !isNaN(serverData.processed) ? serverData.processed : 0;
                var batchTotal = total > 0 ? Math.min(batchSize, Math.max(0, total - ((page - 1) * batchSize))) : batchSize;

                $total.text(total);
                $processed.text(processed);
                $converted.text(converted);
                $failed.text(failed);
                $remaining.text(remainingCount);
                $currentBatch.text(total > 0 ? page + ' / ' + Math.ceil(total / batchSize) : page);
                $percentage.text(percentValue + '%');
                $progressBar.css('width', percentValue + '%').attr('aria-valuenow', percentValue).attr('aria-valuetext', formatTemplate(settings.bulk_percentage_template || '%percent%% complete', { '%percent%': percentValue }));
                if ($progressCount.length) {
                    $progressCount.text(formatTemplate(settings.bulk_progress_count_template || '%converted% / %total% converted', {
                        '%converted%': converted,
                        '%total%': total
                    }));
                }
                setSummary(remainingCount);
                setBatchProgress(page, currentBatchProcessed, batchTotal, total, processed);
            }

            function finish(success, customMessage) {
                var remainingCount = Math.max(total - processed, 0);
                updateStats({ remaining: remainingCount, percentage: total ? Math.min(100, Math.round((processed / total) * 100)) : 0 });
                toggleSpinner(false);
                toggleCancelButton(false);
                togglePauseButton(false);
                activeRequest = null;
                $button.prop('disabled', false).text(settings.bulk_button_text || 'Generate WebP for Existing Images');

                if (success) {
                    setStatus('completed', settings.bulk_completed_label || 'Completed');
                    setMessage(customMessage || settings.bulk_success || 'WebP generation completed.');
                    showNotice('success', settings.bulk_success_notice || 'WebP generation completed successfully.');
                    saveLastRun('success').always(function () {
                        fetchSummary(settings.bulk_refreshing || 'Refreshing conversion stats...');
                    });
                } else {
                    setStatus('error', settings.bulk_failed_label || 'Error');
                    setMessage(customMessage || settings.bulk_error || 'WebP generation failed.');
                    showNotice('error', customMessage || settings.bulk_error_notice || 'WebP generation stopped before completion.');
                    saveLastRun('error').always(function () {
                        fetchSummary(settings.bulk_refreshing || 'Refreshing conversion stats...');
                    });
                }
            }

            function finishPaused() {
                updateStats({ remaining: Math.max(total - processed, 0), percentage: total ? Math.min(100, Math.round((processed / total) * 100)) : 0 });
                toggleSpinner(false);
                togglePauseButton(true, true);
                toggleCancelButton(true);
                activeRequest = null;
                setStatus('paused', settings.bulk_paused_label || 'Paused');
                setMessage(settings.bulk_paused_message || 'WebP conversion is paused. Resume when you are ready.');
                appendLog(settings.bulk_log_paused || 'Conversion paused after the current batch.');
            }

            function finishCancelled() {
                updateStats({ remaining: Math.max(total - processed, 0), percentage: total ? Math.min(100, Math.round((processed / total) * 100)) : 0 });
                toggleSpinner(false);
                toggleCancelButton(false);
                togglePauseButton(false);
                activeRequest = null;
                $button.prop('disabled', false).text(settings.bulk_button_text || 'Generate WebP for Existing Images');
                setStatus('cancelled', settings.bulk_cancelled_label || 'Cancelled');
                setMessage(settings.bulk_cancelled_message || 'WebP conversion cancelled.');
                showNotice('warning', settings.bulk_cancelled_notice || 'WebP conversion was cancelled. Partial progress has been saved.');
                saveLastRun('cancelled').always(function () {
                    fetchSummary(settings.bulk_refreshing || 'Refreshing conversion stats...');
                });
            }

            function processBatch() {
                if (isCancelled) {
                    finishCancelled();
                    return;
                }

                if (isPaused) {
                    finishPaused();
                    return;
                }

                var nextIndex = processed + 1;
                var nextIndex = processed + 1;
                var batchTotal = total > 0 ? Math.min(batchSize, Math.max(0, total - ((page - 1) * batchSize))) : batchSize;
                if (total > 0 && nextIndex <= total) {
                    setMessage(formatTemplate(
                        settings.bulk_progress_template || 'Converting image %current% of %total%',
                        {
                            '%current%': nextIndex,
                            '%total%': total
                        }
                    ));
                } else {
                    setMessage(settings.bulk_processing || 'Preparing next batch...');
                }

                setBatchProgress(page, 0, batchTotal, total, processed);
                appendLog(formatTemplate(
                    settings.bulk_log_batch_started || 'Starting batch %page% (%processed% expected).',
                    {
                        '%page%': page,
                        '%processed%': Math.min(batchSize, total > 0 ? Math.min(batchSize, total - ((page - 1) * batchSize)) : batchSize)
                    }
                ));

                activeRequest = $.post(
                    settings.ajax_url,
                    {
                        action: 'fastlayer_bulk_webp_batch',
                        nonce: settings.nonce,
                        page: page,
                        batch_size: batchSize
                    }
                ).done(function (response) {
                    if (!response || !response.success) {
                        var errorMessage = response && response.data && response.data.message ? response.data.message : (settings.bulk_error || 'WebP generation failed.');
                        finish(false, errorMessage);
                        return;
                    }

                    var data = response.data || {};
                    total = parseInt(data.total, 10) || total;
                    processed = parseInt(data.overall_processed, 10);
                    if (isNaN(processed)) {
                        processed = 0;
                    }
                    converted += parseInt(data.converted, 10) || 0;
                    failed += parseInt(data.failed, 10) || 0;

                    updateStats({
                        remaining: parseInt(data.remaining, 10),
                        percentage: parseInt(data.percentage, 10),
                        processed: parseInt(data.processed, 10)
                    });

                    appendLog(formatTemplate(
                        settings.bulk_log_batch_completed || 'Batch %page% completed: %processed% processed, %converted% converted, %failed% failed.',
                        {
                            '%page%': page,
                            '%processed%': parseInt(data.processed, 10) || 0,
                            '%converted%': parseInt(data.converted, 10) || 0,
                            '%failed%': parseInt(data.failed, 10) || 0
                        }
                    ));

                    if (!total && !data.has_more) {
                        updateStats({ remaining: 0, percentage: 100 });
                        toggleSpinner(false);
                        toggleCancelButton(false);
                        togglePauseButton(false);
                        activeRequest = null;
                        $button.prop('disabled', false).text(settings.bulk_button_text || 'Generate WebP for Existing Images');
                        setStatus('completed', settings.bulk_completed_label || 'Completed');
                        setMessage(settings.bulk_empty_message || 'No images needed WebP conversion.');
                        showNotice('warning', settings.bulk_empty_notice || 'No eligible JPEG or PNG images were found for conversion.');
                        saveLastRun('empty').always(function () {
                            fetchSummary(settings.bulk_refreshing || 'Refreshing conversion stats...');
                        });
                        return;
                    }

                    if (isCancelled) {
                        finishCancelled();
                        return;
                    }

                    if (data.has_more) {
                        page = parseInt(data.next_page, 10) || (page + 1);
                        if (isPaused) {
                            finishPaused();
                            return;
                        }
                        window.setTimeout(processBatch, 150);
                        return;
                    }

                    finish(true, settings.bulk_success || 'WebP generation completed.');
                }).fail(function (xhr) {
                    if (isCancelled) {
                        finishCancelled();
                        return;
                    }

                    var responseMessage = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : (settings.bulk_error || 'WebP generation request failed.');
                    finish(false, responseMessage);
                }).always(function () {
                    activeRequest = null;
                });
            }

            if ($cancelButton.length) {
                $cancelButton.on('click', function (event) {
                    event.preventDefault();
                    if ($cancelButton.prop('disabled')) {
                        return;
                    }

                    isCancelled = true;
                    $cancelButton.prop('disabled', true);
                    setMessage(settings.bulk_cancel_requested || 'Cancelling WebP conversion after the current request...');

                    if (activeRequest && typeof activeRequest.abort === 'function') {
                        activeRequest.abort();
                    }
                });
            }

            if ($pauseButton.length) {
                $pauseButton.on('click', function (event) {
                    event.preventDefault();
                    if ($pauseButton.prop('disabled')) {
                        return;
                    }

                    isPaused = !isPaused;
                    togglePauseButton(true, isPaused);
                    if (isPaused) {
                        setMessage(settings.bulk_pausing || 'Pausing after the current batch...');
                        appendLog(settings.bulk_log_pause_requested || 'Pause requested. Current batch will complete before stopping.');
                    } else {
                        setStatus('running', settings.bulk_running_label || 'Running');
                        setMessage(settings.bulk_resuming || 'Resuming WebP conversion...');
                        appendLog(settings.bulk_log_resumed || 'Resuming conversion from the remaining images.');
                        processBatch();
                    }
                });
            }

            if ($toggleLogsButton.length) {
                $toggleLogsButton.on('click', function (event) {
                    event.preventDefault();
                    setDetailedMode(!detailedMode);
                });
            }

            $button.on('click', function (event) {
                event.preventDefault();
                if ($button.prop('disabled')) {
                    return;
                }

                page = 1;
                total = 0;
                processed = 0;
                converted = 0;
                failed = 0;
                isCancelled = false;
                runStartedAt = Date.now();

                clearNotice();
                $progressWrapper.show();
                if ($toggleLogsButton.length) {
                    setDetailedMode(false);
                }
                $button.prop('disabled', true).text(settings.bulk_running || 'Starting WebP conversion...');
                if ($cancelButton.length) {
                    $cancelButton.prop('disabled', false);
                }
                if ($pauseButton.length) {
                    isPaused = false;
                    togglePauseButton(true, false);
                    $pauseButton.prop('disabled', false);
                }
                setStatus('running', settings.bulk_running_label || 'Running');
                toggleSpinner(true);
                toggleCancelButton(true);
                setMessage(settings.bulk_running || 'Starting WebP conversion...');
                updateStats({ remaining: 0, percentage: 0 });
                processBatch();
            });

            fetchSummary(settings.webp_summary_loading || 'Loading conversion summary...');
        }

        /*
         * Cache preload runs in WP-Cron, so the page that started it has already
         * finished by the time any progress exists. This polls the job state
         * only while a job is actually in flight, and stops for good once the
         * job reaches a final state, so an idle admin page makes no requests.
         */
        var $preloadStatus = $('[data-wpfl-preload-status]');
        if ($preloadStatus.length && settings.ajax_url && settings.preload_status_nonce) {
            var preloadLabels = {
                queued: settings.preload_status_queued,
                running: settings.preload_status_running,
                completed: settings.preload_status_completed,
                completed_with_errors: settings.preload_status_completed_with_errors,
                failed: settings.preload_status_failed,
                stopped: settings.preload_status_stopped
            };

            var preloadIsActive = function () {
                return $preloadStatus.attr('data-wpfl-preload-active') === 'yes';
            };

            var formatPreload = function (template, values) {
                var out = template || '';
                $.each(values, function (key, value) {
                    out = out.replace('%' + key + '%', value);
                });
                return out;
            };

            var renderPreloadErrors = function (errors) {
                var $details = $preloadStatus.find('[data-wpfl-preload-errors]');
                var errors = $.isArray(errors) ? errors : [];

                if (!$details.length) {
                    if (!errors.length) {
                        return;
                    }
                    $details = $('<details>', { 'data-wpfl-preload-errors': '' })
                        .append($('<summary>').text(settings.preload_status_errors_heading || 'Pages that could not be warmed'))
                        .append($('<ul>'));
                    $preloadStatus.append($details);
                }

                var $list = $details.find('ul');
                $list.empty();
                $.each(errors.slice(-20), function (index, error) {
                    $list.append($('<li>').text(
                        formatPreload(settings.preload_status_error_row_template || '%url% (%reason%)', {
                            url: error.url || '',
                            reason: error.reason || ''
                        })
                    ));
                });
                $details.show();
            };

            var renderPreloadState = function (state) {
                state = state || {};

                var status = state.status || '';
                $preloadStatus.attr('data-wpfl-preload-status', status);
                $preloadStatus.find('[data-wpfl-preload-label]')
                    .text(preloadLabels[status] || settings.preload_status_never_run || '');
                $preloadStatus.find('[data-wpfl-preload-progress]')
                    .text(formatPreload(settings.preload_status_progress_template || '%processed% of %total% pages processed', {
                        processed: state.processed || 0,
                        total: state.total || 0
                    }));
                $preloadStatus.find('[data-wpfl-preload-succeeded]')
                    .text(formatPreload(settings.preload_status_warmed_template || '%succeeded% warmed', {
                        succeeded: state.succeeded || 0
                    }));
                $preloadStatus.find('[data-wpfl-preload-failed]')
                    .text(formatPreload(settings.preload_status_failed_template || '%failed% failed', {
                        failed: state.failed || 0
                    }));

                var totalPages = parseInt(state.total, 10) || 0;
                var processedPages = parseInt(state.processed, 10) || 0;
                var percent = totalPages > 0 ? Math.min(100, Math.round((processedPages / totalPages) * 100)) : 0;
                var $barWrap = $preloadStatus.find('.wpfl-preload-progressbar-wrap');
                if ($barWrap.length) {
                    if (totalPages > 0) {
                        $barWrap.show();
                        $('#wpfl-preload-progress-fill').css('width', percent + '%');
                    } else {
                        $barWrap.hide();
                    }
                }

                if (state.message) {
                    var $message = $preloadStatus.find('[data-wpfl-preload-message]');
                    if (!$message.length) {
                        $message = $('<p>', { 'data-wpfl-preload-message': '' });
                        $preloadStatus.append($message);
                    }
                    $message.text(state.message);
                }

                renderPreloadErrors(state.errors);

                var stillActive = status === 'queued' || status === 'running';
                $preloadStatus.attr('data-wpfl-preload-active', stillActive ? 'yes' : 'no');
            };

            var pollPreloadState = function () {
                $.post(settings.ajax_url, {
                    action: settings.preload_status_action,
                    nonce: settings.preload_status_nonce
                }).done(function (response) {
                    if (!response || !response.success) {
                        return;
                    }
                    renderPreloadState(response.data && response.data.state);
                });
            };

            // Each status poll also runs the next batch, so a job started from
            // this page must start polling too: hosts that block loopback
            // requests never run the WP-Cron batches.
            var preloadTimer = null;
            var startPreloadStatusPolling = function () {
                if (preloadTimer) {
                    return;
                }
                preloadTimer = window.setInterval(function () {
                    if (!preloadIsActive()) {
                        window.clearInterval(preloadTimer);
                        preloadTimer = null;
                        return;
                    }
                    pollPreloadState();
                }, 5000);

                pollPreloadState();
            };
            window.wpflStartPreloadStatusPolling = startPreloadStatusPolling;

            if (preloadIsActive()) {
                startPreloadStatusPolling();
            }
        }

        
                /* -------------------------------------------------------------------------
         * One-Click Performance Presets (Premium Modal & AJAX Flow)
         * ---------------------------------------------------------------------- */
        var $presetModal = $('#wpfl-preset-modal');
        if ($presetModal.length) {
            var $presetModalTitle = $('#wpfl-preset-modal-title');
            var $presetModalSubtitle = $('#wpfl-preset-modal-subtitle');
            var $presetModalDesc = $('#wpfl-preset-modal-desc');
            var $presetModalFeaturesWrap = $('#wpfl-preset-modal-features-wrap');
            var $presetModalFeaturesList = $('#wpfl-preset-modal-features-list');
            var $presetModalProgress = $('#wpfl-preset-modal-progress');
            var $presetModalStatus = $('#wpfl-preset-modal-status');
            var $presetModalSteps = $('#wpfl-preset-modal-steps');
            var $presetModalSuccess = $('#wpfl-preset-modal-success');
            var $presetModalError = $('#wpfl-preset-modal-error');
            var $presetModalCancel = $('#wpfl-preset-modal-cancel');
            var $presetModalConfirm = $('#wpfl-preset-modal-confirm');
            var $presetModalClose = $('#wpfl-preset-modal-close');
            var selectedPresetKey = '';
            var selectedPresetName = '';
            var presetIsRunning = false;

            var openPresetModal = function (presetKey, presetName, presetDesc, highlights, isActive) {
                selectedPresetKey = presetKey;
                selectedPresetName = presetName;
                presetIsRunning = false;

                $presetModalTitle.text(settings.preset_confirm_title || 'Apply Performance Preset');
                $presetModalSubtitle.text(presetName);
                $presetModalDesc.prop('hidden', false).show().text(presetDesc || settings.preset_confirm_desc || 'This will optimize caching, CSS/JS delivery, and script execution tailored for this profile. Any custom exclusions and CDN settings will be preserved.');

                $presetModalFeaturesList.empty();
                if (Array.isArray(highlights) && highlights.length) {
                    highlights.forEach(function (item) {
                        $presetModalFeaturesList.append('<li><span class="dashicons dashicons-yes"></span> <span>' + $('<div>').text(item).html() + '</span></li>');
                    });
                    $presetModalFeaturesWrap.prop('hidden', false).show();
                } else {
                    $presetModalFeaturesWrap.prop('hidden', true).hide();
                }

                $presetModalProgress.prop('hidden', true).hide().attr('data-state', 'running');
                $presetModalStatus.prop('hidden', true).hide().empty();
                $presetModalSteps.prop('hidden', true).hide();
                $presetModalSteps.find('.wpfl-preset-step').removeClass('is-active is-done').find('.dashicons').attr('class', 'dashicons dashicons-marker');
                $presetModalSuccess.prop('hidden', true).hide();
                $presetModalError.prop('hidden', true).hide();

                $presetModalCancel.prop('hidden', false).show().text(settings.preset_btn_cancel || 'Cancel');
                $presetModalConfirm.prop('hidden', false).show().prop('disabled', false);
                $presetModalClose.prop('hidden', true).hide();

                if (isActive === '1' || isActive === true) {
                    $presetModalConfirm.html('<span class="dashicons dashicons-update"></span> ' + (settings.preset_btn_apply || 'Confirm & Apply'));
                } else {
                    $presetModalConfirm.html('<span class="dashicons dashicons-performance"></span> ' + (settings.preset_btn_apply || 'Confirm & Apply'));
                }

                $presetModal.prop('hidden', false).show().addClass('is-open');
                $('body').addClass('wpfl-preset-modal-open');
            };

            var closePresetModal = function () {
                if (presetIsRunning) {
                    return;
                }
                $presetModal.prop('hidden', true).hide().removeClass('is-open');
                $('body').removeClass('wpfl-preset-modal-open');
            };

            var executeApplyPreset = function () {
                if (!selectedPresetKey || presetIsRunning) {
                    return;
                }
                presetIsRunning = true;

                $presetModalDesc.prop('hidden', true).hide();
                $presetModalFeaturesWrap.prop('hidden', true).hide();
                $presetModalProgress.prop('hidden', false).show().attr('data-state', 'running');
                $presetModalStatus.prop('hidden', false).show().html('<span class="dashicons dashicons-update" style="animation: wpfl-spin 1s linear infinite;"></span> ' + (settings.preset_applying || 'Applying preset settings...'));
                $presetModalSteps.prop('hidden', false).show();

                var $stepSettings = $presetModalSteps.find('[data-step="settings"]');
                var $stepConfig = $presetModalSteps.find('[data-step="config"]');
                var $stepCache = $presetModalSteps.find('[data-step="cache"]');

                $stepSettings.addClass('is-active').find('.dashicons').attr('class', 'dashicons dashicons-update');
                $presetModalCancel.prop('hidden', true).hide();
                $presetModalConfirm.prop('hidden', true).hide();
                $presetModalClose.prop('hidden', true).hide();

                setTimeout(function () {
                    $stepSettings.removeClass('is-active').addClass('is-done').find('.dashicons').attr('class', 'dashicons dashicons-yes-alt');
                    $stepConfig.addClass('is-active').find('.dashicons').attr('class', 'dashicons dashicons-update');
                    $presetModalStatus.html('<span class="dashicons dashicons-update" style="animation: wpfl-spin 1s linear infinite;"></span> ' + (settings.preset_syncing_config || 'Writing static drop-in configuration...'));
                }, 400);

                setTimeout(function () {
                    $stepConfig.removeClass('is-active').addClass('is-done').find('.dashicons').attr('class', 'dashicons dashicons-yes-alt');
                    $stepCache.addClass('is-active').find('.dashicons').attr('class', 'dashicons dashicons-update');
                    $presetModalStatus.html('<span class="dashicons dashicons-update" style="animation: wpfl-spin 1s linear infinite;"></span> ' + (settings.preset_clearing_cache || 'Purging existing page & asset caches...'));
                }, 800);

                $.post(settings.ajax_url, {
                    action: settings.preset_action || 'fastlayer_apply_preset_ajax',
                    nonce: settings.preset_nonce,
                    preset: selectedPresetKey
                }).done(function (response) {
                    if (response && response.success && $('[data-wpfl-settings-tab="boost"]').length) {
                        // Refresh the form so a later save cannot restore values from before the preset.
                        window.location.reload();
                        return;
                    }
                    setTimeout(function () {
                        presetIsRunning = false;
                        if (response && response.success) {
                            $stepCache.removeClass('is-active').addClass('is-done').find('.dashicons').attr('class', 'dashicons dashicons-yes-alt');
                            $presetModalProgress.attr('data-state', 'success');
                            $presetModalStatus.prop('hidden', true).hide();
                            $presetModalTitle.text(settings.preset_success_title || 'Preset Activated Successfully!');
                            $presetModalSuccess.prop('hidden', false).show().find('.wpfl-preset-modal-feedback-text').text(response.data.message || 'Preset applied successfully.');
                            $presetModalClose.prop('hidden', false).show();

                            $('.wpfl-preset-card').removeClass('wpfl-preset-card-active');
                            $('.wpfl-preset-card .wpfl-preset-active-pill').prop('hidden', true);
                            $('.wpfl-preset-btn').each(function () {
                                var $btn = $(this);
                                if ($btn.data('preset') === selectedPresetKey) {
                                    $btn.closest('.wpfl-preset-card').addClass('wpfl-preset-card-active');
                                    $btn.closest('.wpfl-preset-card').find('.wpfl-preset-active-pill').prop('hidden', false);
                                    $btn.data('is-active', '1');
                                } else {
                                    $btn.data('is-active', '0');
                                }
                            });
                            if (typeof window.wpflUpdateHealthCard === 'function' && response.data && response.data.health) {
                                window.wpflUpdateHealthCard(response.data.health);
                            }
                            if (response.data && response.data.preload_started && typeof window.wpflStartWarmupPolling === 'function') {
                                window.wpflStartWarmupPolling();
                            }
                        } else {
                            $presetModalProgress.attr('data-state', 'error');
                            $presetModalStatus.prop('hidden', true).hide();
                            $presetModalTitle.text(settings.preset_error_title || 'Failed to Apply Preset');
                            var errorMsg = response && response.data && response.data.message ? response.data.message : 'Unknown error occurred while applying preset.';
                            $presetModalError.prop('hidden', false).show().find('.wpfl-preset-modal-feedback-text').text(errorMsg);
                            $presetModalCancel.prop('hidden', false).show().text('Close');
                        }
                    }, 1200);
                }).fail(function (xhr) {
                    setTimeout(function () {
                        presetIsRunning = false;
                        $presetModalProgress.attr('data-state', 'error');
                        $presetModalStatus.prop('hidden', true).hide();
                        $presetModalTitle.text(settings.preset_error_title || 'Failed to Apply Preset');
                        var errMsg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : 'Network communication error.';
                        $presetModalError.prop('hidden', false).show().find('.wpfl-preset-modal-feedback-text').text(errMsg);
                        $presetModalCancel.prop('hidden', false).show().text('Close');
                    }, 1200);
                });
            };
        }

        /* -------------------------------------------------------------------------
         * Live Google PageSpeed Insights Audit Handler
         * ---------------------------------------------------------------------- */
        $('#wpfl-rebuild-cache').on('click', function () {
            var $button = $(this);
            var $status = $('#wpfl-rebuild-status');
            $button.prop('disabled', true);
            $status.text('');

            $.post(settings.ajax_url, {
                action: 'fastlayer_clear_cache_ajax',
                nonce: settings.clear_cache_nonce
            }).then(function (cleared) {
                if (!cleared || !cleared.success) {
                    return $.Deferred().reject(settings.rebuild_purge_failed);
                }
                $('#wpfl-stat-cached-pages-count').text('0');
                return $.post(settings.ajax_url, {
                    action: 'fastlayer_manual_preload_ajax',
                    nonce: settings.preload_nonce
                }).then(function (warm) {
                    if (!warm || (!warm.success && (!warm.data || warm.data.status !== 'busy'))) {
                        return $.Deferred().reject(settings.rebuild_warm_failed);
                    }
                }, function () {
                    return $.Deferred().reject(settings.rebuild_warm_failed);
                });
            }).done(function () {
                $status.text(settings.rebuild_queued);
                if (typeof window.wpflStartWarmupPolling === 'function') {
                    window.wpflStartWarmupPolling();
                }
                if (typeof window.wpflStartPreloadStatusPolling === 'function') {
                    $('[data-wpfl-preload-status]').attr('data-wpfl-preload-active', 'yes');
                    window.wpflStartPreloadStatusPolling();
                }
            }).fail(function (message) {
                $status.text(typeof message === 'string' ? message : settings.rebuild_purge_failed);
            }).always(function () {
                $button.prop('disabled', false);
            });
        });

        var $pagespeedBtn = $('#wpfl-run-pagespeed-btn');
        if ($pagespeedBtn.length) {
            $pagespeedBtn.on('click', function (event) {
                event.preventDefault();
                var $btn = $(this);
                if ($btn.prop('disabled')) {
                    return;
                }

                var $statusLabel = $('#wpfl-pagespeed-status-label');
                var $strategyLabel = $('#wpfl-pagespeed-strategy-label');
                var $card = $('#wpfl-pagespeed-display');
                var originalBtnHtml = $btn.html();
                var originalLabel = $strategyLabel.text();
                var waitText = settings.pagespeed_running || 'Running mobile and desktop audits. This takes about a minute.';

                $btn.prop('disabled', true).attr('aria-busy', 'true').text(settings.pagespeed_button_running || 'Auditing...');
                $card.addClass('is-loading');
                $strategyLabel.text(waitText);
                $statusLabel.text(waitText);

                // Both strategies run in parallel; each result is stored server-side,
                // so the page reloads to render both gauges from the saved audits.
                var runAudit = function (strategy) {
                    var deferred = $.Deferred();
                    $.post(settings.ajax_url, {
                        action: settings.pagespeed_action || 'fastlayer_fetch_pagespeed',
                        nonce: settings.pagespeed_nonce,
                        strategy: strategy
                    }).done(function (response) {
                        if (response && response.success) {
                            deferred.resolve({ ok: true });
                        } else {
                            deferred.resolve({ ok: false, message: response && response.data && response.data.message });
                        }
                    }).fail(function (xhr) {
                        var data = xhr.responseJSON && xhr.responseJSON.data;
                        deferred.resolve({
                            ok: false,
                            message: data && data.message,
                            reportUrl: data && data.report_url,
                            needsKey: !!(data && data.needs_key)
                        });
                    });
                    return deferred.promise();
                };

                $.when(runAudit('mobile'), runAudit('desktop')).done(function (mobile, desktop) {
                    if (mobile.ok || desktop.ok) {
                        window.location.reload();
                        return;
                    }
                    var err = mobile.message || desktop.message || settings.pagespeed_failed || 'The audit could not finish. Google needs a public site address.';
                    $card.removeClass('is-loading');
                    $btn.prop('disabled', false).removeAttr('aria-busy').html(originalBtnHtml);
                    $strategyLabel.text(originalLabel);
                    $statusLabel.text(err);
                    $card.find('.wpfl-v4-audit-error').remove();
                    var $error = $('<div class="wpfl-v4-audit-error" role="alert"></div>').append($('<p></p>').text(err));
                    var reportUrl = mobile.reportUrl || desktop.reportUrl;
                    if (reportUrl && /^https:\/\/pagespeed\.web\.dev\//.test(reportUrl)) {
                        $error.append($('<a class="wpfl-v4-btn is-sm" target="_blank" rel="noopener noreferrer"></a>').attr('href', reportUrl).text(settings.pagespeed_report_link || 'Open PageSpeed Insights'));
                    }
                    if (mobile.needsKey || desktop.needsKey) {
                        $('<ol></ol>').append(
                            $('<li></li>').append($('<a href="https://developers.google.com/speed/docs/insights/v5/get-started" target="_blank" rel="noopener noreferrer"></a>').text(settings.pagespeed_key_get || 'Get a free API key from Google')),
                            $('<li></li>').text((settings.pagespeed_key_add || 'Add this line to wp-config.php with your key:') + ' ').append($('<code></code>').text("define( 'FASTLAYER_PAGESPEED_API_KEY', 'your-key' );")),
                            $('<li></li>').text(settings.pagespeed_key_run || 'Run the audit again.')
                        ).appendTo($error);
                    }
                    $error.appendTo($card);
                });
            });
        }

        if ($presetModal.length) {
            $(document).on('click', '.wpfl-preset-btn', function (event) {
                event.preventDefault();
                var $btn = $(this);
                var presetKey = $btn.data('preset') || $btn.closest('form').find('input[name="preset"]').val();
                var presetName = $btn.data('preset-name') || $btn.closest('.wpfl-preset-card').find('h3').text();
                var presetDesc = $btn.data('preset-desc') || $btn.closest('.wpfl-preset-card').find('.wpfl-preset-desc').text();
                var highlights = $btn.data('preset-highlights');
                if (typeof highlights === 'string') {
                    try { highlights = JSON.parse(highlights); } catch (e) { highlights = []; }
                }
                var isActive = $btn.data('is-active');
                openPresetModal(presetKey, presetName, presetDesc, highlights, isActive);
            });

            $(document).on('click', '#wpfl-preset-modal-confirm', function (event) {
                event.preventDefault();
                executeApplyPreset();
            });

            $(document).on('click', '#wpfl-preset-modal-cancel, #wpfl-preset-modal-close, #wpfl-preset-modal-close-x, .wpfl-preset-modal-backdrop', function (event) {
                event.preventDefault();
                closePresetModal();
            });

            $presetModal.on('click', function (event) {
                if (event.target === this && !presetIsRunning) {
                    closePresetModal();
                }
            });

            $(document).on('keydown', function (event) {
                if (event.key === 'Escape' && !presetIsRunning && $presetModal.hasClass('is-open')) {
                    closePresetModal();
                }
            });
        }

        /* -------------------------------------------------------------------------
         * Import/Export Settings File Input Handler
         * ---------------------------------------------------------------------- */
        var $importFileInput = $('#fastlayer_settings_file, #fastlayer_settings_file_import');
        var $importFileLabel = $('#fastlayer_settings_file_label, #fastlayer_settings_file_label_import');
        var $importBtn = $('#wpfl-import-settings-btn, #wpfl-import-settings-page-btn');
        if ($importFileInput.length && $importBtn.length) {
            $importFileInput.on('change', function () {
                var files = this.files;
                if (files.length && files[0].name) {
                    var fileName = files[0].name;
                    $importFileLabel.text(fileName);
                    $importBtn.prop('disabled', false);
                } else {
                    $importFileLabel.text(settings.import_choose_file || 'Choose JSON file');
                    $importBtn.prop('disabled', true);
                }
            });
        }

        /* -------------------------------------------------------------------------
         * Interactive Animated Action Buttons (Purge Cache & Warm Preload)
         * ---------------------------------------------------------------------- */
        var $purgeBtn = $('#wpfl-btn-purge-cache');
        if ($purgeBtn.length) {
            $purgeBtn.on('click', function (event) {
                var $btn = $(this);
                if ($btn.hasClass('is-animating') || $btn.hasClass('is-success')) {
                    event.preventDefault();
                    return;
                }

                event.preventDefault();
                $btn.addClass('is-animating').prop('disabled', true);

                var $form = $btn.closest('form');
                var $bar = $btn.find('.wpfl-btn-progress-bar');
                var $label = $btn.find('.wpfl-btn-label');
                var $trashWrap = $btn.find('.wpfl-trash-icon-wrap');
                var $stage = $btn.find('.wpfl-particle-stage');
                var defaultText = $label.text().trim() || $btn.data('default-text') || 'Purge All Cache';

                var totalDuration = 1800;
                var startTime = Date.now();
                var ajaxDone = false;
                var ajaxSuccess = false;
                var ajaxStats = null;
                var particleTimer = null;
                var progressTimer = null;

                // Fire parallel AJAX call
                if (settings.ajax_url && settings.clear_cache_nonce) {
                    $.ajax({
                        url: settings.ajax_url,
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            action: 'fastlayer_clear_cache_ajax',
                            nonce: settings.clear_cache_nonce
                        },
                        success: function (res) {
                            ajaxDone = true;
                            ajaxSuccess = !!(res && res.success);
                            if (ajaxSuccess && res.data && res.data.stats) {
                                ajaxStats = res.data.stats;
                            }
                        },
                        error: function () {
                            ajaxDone = true;
                            ajaxSuccess = false;
                        }
                    });
                } else {
                    ajaxDone = true;
                    ajaxSuccess = false;
                }

                // Spawn particles flowing into the trash can
                var particleCount = 0;
                var maxParticles = 9;
                particleTimer = window.setInterval(function () {
                    if (particleCount >= maxParticles) {
                        window.clearInterval(particleTimer);
                        return;
                    }
                    particleCount++;

                    // Calculate destination relative to trash icon
                    var btnOffset = $btn.offset();
                    var trashOffset = $trashWrap.offset();
                    var targetX = (trashOffset.left - btnOffset.left) + 4;
                    var targetY = (trashOffset.top - btnOffset.top) + 4;

                    // Random spawn point on the right 60% of the button
                    var startX = ($btn.outerWidth() * (0.55 + Math.random() * 0.35));
                    var startY = ($btn.outerHeight() * (0.2 + Math.random() * 0.5));

                    var deltaX = targetX - startX;
                    var deltaY = targetY - startY;

                    var $particle = $('<span class="wpfl-cache-file-item"></span>');
                    $particle.css({
                        left: startX + 'px',
                        top: startY + 'px',
                        '--target-x': deltaX + 'px',
                        '--target-y': deltaY + 'px'
                    });

                    $stage.append($particle);

                    // When particle lands inside the trash can (~460ms)
                    window.setTimeout(function () {
                        $trashWrap.removeClass('is-chomp');
                        void $trashWrap[0].offsetWidth;
                        $trashWrap.addClass('is-chomp');
                    }, 460);

                    // Clean up DOM particle
                    window.setTimeout(function () {
                        $particle.remove();
                    }, 650);
                }, 130);

                // Progress Bar & Percentage Updates
                progressTimer = window.setInterval(function () {
                    var elapsed = Date.now() - startTime;
                    var pct = Math.min(92, Math.round((elapsed / totalDuration) * 92));

                    if (pct < 30) {
                        $label.text('Purging cache... ' + pct + '%');
                    } else if (pct < 65) {
                        $label.text('Shredding files... ' + pct + '%');
                    } else {
                        $label.text('Cleaning storage... ' + pct + '%');
                    }
                    $bar.css('width', pct + '%');

                    // If elapsed totalDuration and AJAX returned
                    if (elapsed >= totalDuration && ajaxDone) {
                        window.clearInterval(progressTimer);
                        window.clearInterval(particleTimer);

                        if (ajaxSuccess) {
                            $bar.css('width', '100%');
                            $btn.removeClass('is-animating').addClass('is-success');
                            $label.html('<span class="wpfl-success-checkmark">✓</span> All Cache Purged!');

                            if (ajaxStats) {
                                $('#wpfl-stat-cached-pages-count').text(ajaxStats.files || '0');
                                $('#wpfl-stat-cache-size-val').text(ajaxStats.size || '0 B');
                            } else {
                                $('#wpfl-stat-cached-pages-count').text('0');
                                $('#wpfl-stat-cache-size-val').text('0 B');
                            }
                            $('#wpfl-cache-overview')
                                .toggleClass('is-empty-cache', !ajaxStats || !parseInt(ajaxStats.files, 10))
                                .removeClass('is-warming');

                            window.setTimeout(function () {
                                $btn.removeClass('is-success').prop('disabled', false);
                                $bar.css('width', '0%');
                                $label.text(defaultText);
                            }, 1800);
                        } else {
                            $form.off('submit').submit();
                        }
                    }
                }, 40);
            });
        }

        var $preloadBtn = $('#wpfl-btn-preload-cache');
        if ($preloadBtn.length) {
            $preloadBtn.on('click', function (event) {
                var $btn = $(this);
                if ($btn.hasClass('is-animating') || $btn.hasClass('is-success')) {
                    event.preventDefault();
                    return;
                }

                event.preventDefault();
                $btn.addClass('is-animating').prop('disabled', true);

                var $form = $btn.closest('form');
                var $bar = $btn.find('.wpfl-btn-progress-bar');
                var $label = $btn.find('.wpfl-btn-label');
                var $stage = $btn.find('.wpfl-particle-stage');
                var defaultText = $label.text().trim() || $btn.data('default-text') || 'Warm Cache (Preload)';

                var totalDuration = 1800;
                var startTime = Date.now();
                var ajaxDone = false;
                var ajaxSuccess = false;
                var sparkTimer = null;
                var progressTimer = null;

                // Fire parallel AJAX call
                if (settings.ajax_url && settings.preload_nonce) {
                    $.ajax({
                        url: settings.ajax_url,
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            action: 'fastlayer_manual_preload_ajax',
                            nonce: settings.preload_nonce
                        },
                        success: function (res) {
                            ajaxDone = true;
                            ajaxSuccess = !!(res && res.success);
                        },
                        error: function () {
                            ajaxDone = true;
                            ajaxSuccess = false;
                        }
                    });
                } else {
                    ajaxDone = true;
                    ajaxSuccess = false;
                }

                // Emit energetic warming sparks across the button
                var sparkCount = 0;
                var maxSparks = 10;
                sparkTimer = window.setInterval(function () {
                    if (sparkCount >= maxSparks) {
                        window.clearInterval(sparkTimer);
                        return;
                    }
                    sparkCount++;

                    var btnWidth = $btn.outerWidth();
                    var startX = 28;
                    var startY = $btn.outerHeight() / 2;
                    var targetDist = (btnWidth - 40) * (0.4 + Math.random() * 0.6);
                    var spreadY = (Math.random() - 0.5) * 20;

                    var $spark = $('<span class="wpfl-energy-spark"></span>');
                    $spark.css({
                        left: startX + 'px',
                        top: startY + 'px',
                        '--spark-x': targetDist + 'px',
                        '--spark-y': spreadY + 'px'
                    });

                    $stage.append($spark);

                    window.setTimeout(function () {
                        $spark.remove();
                    }, 620);
                }, 120);

                // Progress Bar & Percentage Updates
                progressTimer = window.setInterval(function () {
                    var elapsed = Date.now() - startTime;
                    var pct = Math.min(92, Math.round((elapsed / totalDuration) * 92));

                    if (pct < 30) {
                        $label.text('Scanning URLs... ' + pct + '%');
                    } else if (pct < 65) {
                        $label.text('Warming pages... ' + pct + '%');
                    } else {
                        $label.text('Priming cache... ' + pct + '%');
                    }
                    $bar.css('width', pct + '%');

                    if (elapsed >= totalDuration && ajaxDone) {
                        window.clearInterval(progressTimer);
                        window.clearInterval(sparkTimer);

                        if (ajaxSuccess) {
                            $bar.css('width', '100%');
                            $btn.removeClass('is-animating').addClass('is-success');
                            $label.html('<span class="wpfl-success-checkmark">🚀</span> Preload Started!');
                            $('#wpfl-cache-overview.is-empty-cache').addClass('is-warming');

                            var $preloadStatus = $('[data-wpfl-preload-status]');
                            if ($preloadStatus.length) {
                                $preloadStatus.attr('data-wpfl-preload-active', 'yes');
                                $preloadStatus.find('[data-wpfl-preload-label]').text('Running');
                                $preloadStatus.find('.wpfl-preload-progressbar-wrap').show();
                            }
                            if (typeof window.wpflStartPreloadStatusPolling === 'function') {
                                window.wpflStartPreloadStatusPolling();
                            }

                            window.setTimeout(function () {
                                $btn.removeClass('is-success').prop('disabled', false);
                                $bar.css('width', '0%');
                                $label.text(defaultText);
                            }, 1800);
                        } else {
                            $form.off('submit').submit();
                        }
                    }
                }, 40);
            });
        }

        /* -------------------------------------------------------------------------
         * Fonts Optimization Preload Presets
         * ---------------------------------------------------------------------- */
        var $fontsTextarea = $('#wpfl-preload-fonts-list');
        if ($fontsTextarea.length) {
            var addFontsToList = function (fontsToAdd) {
                var currentVal = $fontsTextarea.val().trim();
                var lines = currentVal ? currentVal.split('\n').map(function (l) { return l.trim(); }).filter(Boolean) : [];
                var added = 0;
                fontsToAdd.forEach(function (font) {
                    if (lines.indexOf(font) === -1) {
                        lines.push(font);
                        added++;
                    }
                });
                $fontsTextarea.val(lines.join('\n')).trigger('change');
                if (window.wp && window.wp.a11y && window.wp.a11y.speak) {
                    window.wp.a11y.speak('Fonts added to preload list.');
                }
            };

            $('#wpfl-preset-elementor-fa').on('click', function (e) {
                e.preventDefault();
                addFontsToList([
                    '/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-solid-900.woff2',
                    '/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-brands-400.woff2'
                ]);
            });

            $('#wpfl-preset-elementor-eicons').on('click', function (e) {
                e.preventDefault();
                addFontsToList([
                    '/wp-content/plugins/elementor/assets/lib/eicons/fonts/eicons.woff2'
                ]);
            });

            $('#wpfl-clear-preload-fonts').on('click', function (e) {
                e.preventDefault();
                if (window.confirm('Clear all font preload entries?')) {
                    $fontsTextarea.val('').trigger('change');
                }
            });
        }

        // Auto-dismiss save success pill next to Save button
        var $saveSuccessPill = $('#wpfl-save-success-pill');
        if ($saveSuccessPill.length) {
            setTimeout(function () {
                $saveSuccessPill.addClass('wpfl-pill-fadeout');
                setTimeout(function () {
                    $saveSuccessPill.remove();
                }, 500);
            }, 4000);
        }

        /* -------------------------------------------------------------------------
         * Interactive Option Details & Examples Modal Hub
         * ---------------------------------------------------------------------- */
        var optionTitles = (window.fastLayerAdmin && window.fastLayerAdmin.option_titles) || {};
        var OPTION_GUIDES = {
            /* ===================== CACHE TAB ===================== */
            enable_cache: {
                title: optionTitles.enable_cache,
                category: 'Page Cache',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Generates ultra-fast static HTML snapshots of your WordPress pages and serves them directly via the advanced-cache.php drop-in before WordPress core, plugins, or MySQL queries run. This cuts Time to First Byte (TTFB) by up to 90%.',
                recommendation: 'Keep this enabled at all times on production websites. Logged-in administrators, WooCommerce cart/checkout pages, and POST requests are automatically bypassed for safety.',
                examples: [
                    {
                        label: 'How Cached Requests Are Served (Response Header / HTML Footer)',
                        code: '<!-- Cached by WP FastLayer (Static Drop-in Engine) -->\nCache-Control: public, max-age=36000'
                    },
                    {
                        label: 'Bypass Cache Temporarily on Any URL for Testing',
                        code: 'https://yourdomain.com/sample-page/?nocache=1'
                    }
                ],
                tip: 'If you update theme templates via FTP, click "Purge All Cache" in the top admin bar or Dashboard so visitors immediately see the new layout.'
            },
            enable_cache_gzip: {
                title: optionTitles.enable_cache_gzip,
                category: 'Page Cache',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Writes an atomic .html.gz file alongside each cached HTML page so the drop-in streams pre-compressed responses directly to gzip-capable browsers without burning PHP CPU per request.',
                recommendation: 'Enable when Page Caching is active. FastLayer automatically skips gzip output if zlib.output_compression or ob_gzhandler is already active to prevent double compression.',
                examples: [
                    {
                        label: 'Response Headers on Gzip Cache Hit',
                        code: 'X-Cache-Status: HIT\nContent-Encoding: gzip\nVary: Accept, Accept-Encoding'
                    }
                ],
                tip: 'Clearing cache removes both .html and .html.gz files atomically.'
            },
            enable_mobile_cache: {
                title: optionTitles.enable_mobile_cache,
                category: 'Page Cache',
                impact: 'Medium Impact · Conditional',
                impactType: 'optional',
                overview: 'Splits cached HTML into separate desktop and mobile buckets using the same User-Agent and Sec-CH-UA-Mobile rules as WordPress wp_is_mobile(). Automatically activates when ImageKit CDN is enabled.',
                recommendation: 'Enable if your theme or plugins serve different markup on mobile vs desktop. FastLayer emits Vary: User-Agent and s-maxage=0 so reverse proxies do not mix mobile and desktop responses.',
                examples: [
                    {
                        label: 'Proxy-Safe Mobile Cache Headers',
                        code: 'Vary: Accept, User-Agent\nCache-Control: public, max-age=36000, s-maxage=0'
                    }
                ],
                tip: 'When enabled, cache preloading warms both desktop and mobile variants automatically.'
            },
            enable_browser_cache: {
                title: optionTitles.enable_browser_cache,
                category: 'Page Cache',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Writes safe <IfModule mod_expires.c> and Cache-Control directives into the site-root .htaccess file on Apache and LiteSpeed servers so repeat visitors load CSS, JS, fonts, and images from local browser cache.',
                recommendation: 'Enable on Apache or LiteSpeed hosting. HTML stays at 0 seconds so updates show immediately while static assets cache for 1 year. Removed cleanly on deactivation.',
                examples: [
                    {
                        label: 'Apache Marker Block',
                        code: '# BEGIN FastLayer Browser Cache\n<IfModule mod_expires.c>\nExpiresActive On\n</IfModule>\n# END FastLayer Browser Cache'
                    }
                ],
                tip: 'On Nginx servers, copy the Nginx snippet displayed in this section into your server block instead.'
            },
            enable_htaccess_gzip: {
                title: optionTitles.enable_htaccess_gzip,
                category: 'Page Cache',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Adds <IfModule mod_deflate.c> and <IfModule mod_brotli.c> directives inside the FastLayer Browser Cache .htaccess block to compress CSS, JS, JSON, SVG, and font assets at the web server layer.',
                recommendation: 'Enable on Apache or LiteSpeed servers when host-level compression is not already configured. Safe on servers without mod_brotli because every block is wrapped in <IfModule>.',
                examples: [
                    {
                        label: 'Verify Compression in DevTools',
                        code: 'Content-Encoding: gzip (or br)\nVary: Accept-Encoding'
                    }
                ],
                tip: 'FastLayer automatically backs up .htaccess before writing and removes its directives on deactivation.'
            },
            enable_youtube_facade: {
                title: optionTitles.enable_youtube_facade,
                category: 'Media',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Replaces heavy YouTube embed iframes with a lightweight thumbnail and accessible play button. The real iframe player only loads when a visitor clicks.',
                recommendation: 'Enable on any site embedding YouTube videos. Saves 500 KB–1 MB of third-party scripts per video and dramatically improves LCP and TBT.',
                examples: [
                    {
                        label: 'Skip Facade for a Specific Iframe',
                        code: '<iframe src="https://www.youtube.com/embed/VIDEO_ID" data-no-lazy="1"></iframe>'
                    }
                ],
                tip: 'Preconnects to YouTube on pointer hover so video playback starts immediately on click.'
            },
            enable_image_dimensions: {
                title: optionTitles.enable_image_dimensions,
                category: 'Media',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Resolves intrinsic width and height for local images missing dimension attributes using zero-I/O filename sizing and bounded local file inspection, preventing Cumulative Layout Shift (CLS).',
                recommendation: 'Safe to enable on every site. External URLs, SVGs, data URIs, and already-dimensioned images are automatically skipped.',
                examples: [
                    {
                        label: 'Injected Attributes',
                        code: '<img src="/wp-content/uploads/hero-1200x800.jpg" width="1200" height="800">'
                    }
                ],
                tip: 'Never stores transients in wp_options and caps filesystem lookups at 50 per page.'
            },
            enable_lazyload_bg_images: {
                title: optionTitles.enable_lazyload_bg_images,
                category: 'Media',
                impact: 'Medium Impact · Recommended',
                impactType: 'recommended',
                overview: 'Defers off-screen inline background-image styles via IntersectionObserver while automatically preserving LCP hero backgrounds and logos.',
                recommendation: 'Enable on pages with multiple background banners below the fold.',
                examples: [
                    {
                        label: 'Opt Out a Specific Section',
                        code: '<section class="banner skip-lazy" style="background-image:url(...)">'
                    }
                ],
                tip: 'Add class names or image filenames to Lazy Load Exclusions if an above-the-fold background should load immediately.'
            },
            enable_js_delay_inline: {
                title: optionTitles.enable_js_delay_inline,
                category: 'JS Optimization',
                impact: 'High Impact · Test Layout',
                impactType: 'caution',
                overview: 'Delays raw inline and hardcoded <script> tags matching safe analytics, tag manager, pixel, and chat widget patterns until first user interaction, with scoped listener replay and non-link click replay.',
                recommendation: 'Test interactive widgets and analytics firing after enabling. Cookie consent managers (Cookiebot, CookieYes, Complianz, OneTrust, Borlabs, iubenda), JSON-LD, and document.write() scripts are never delayed.',
                examples: [
                    {
                        label: 'Opt Out a Custom Inline Script',
                        code: '<script data-no-delay="1">/* runs immediately */</script>'
                    }
                ],
                tip: 'Requires Enable Smart JS Delay to be turned on.'
            },
            enable_google_fonts_local: {
                title: optionTitles.enable_google_fonts_local,
                category: 'Fonts',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Queues Google Fonts stylesheets for non-blocking background download into uploads/wp-fastlayer-fonts/ via WP-Cron, serving local .woff2 files with font-display: swap from your own origin.',
                recommendation: 'Eliminates external fonts.googleapis.com / fonts.gstatic.com requests without slowing down first-visit TTFB.',
                examples: [
                    {
                        label: 'Local Storage Directory',
                        code: 'wp-content/uploads/wp-fastlayer-fonts/gf-<hash>.css'
                    }
                ],
                tip: 'The local fonts folder survives normal page cache clears and is removed automatically on uninstall.'
            },
            enable_rucss_external: {
                title: optionTitles.enable_rucss_external,
                category: 'HTML & CSS',
                impact: 'Medium Impact · Test Layout',
                impactType: 'caution',
                overview: 'Applies FastLayer\'s conservative unused-CSS pruner to local external stylesheets and caches pruned copies under uploads/wp-fastlayer-min/rucss/ with automatic 7-day garbage collection.',
                recommendation: 'Sheets containing @media, @supports, @keyframes, or unbalanced braces are kept byte-for-byte unchanged for layout safety.',
                examples: [
                    {
                        label: 'Cache Directory & Cap',
                        code: 'wp-content/uploads/wp-fastlayer-min/rucss/ (max 500 files, 7-day GC)'
                    }
                ],
                tip: 'Requires Smart Unused CSS Engine (RUCSS) to be enabled.'
            },
            enable_cloudflare_addon: {
                title: optionTitles.enable_cloudflare_addon,
                category: 'Add-ons',
                impact: 'High Impact · Conditional',
                impactType: 'optional',
                overview: 'Synchronizes FastLayer cache clears with Cloudflare edge caches in non-blocking batches of 30 URLs or full purge. API tokens are read exclusively from the FASTLAYER_CF_API_TOKEN constant in wp-config.php.',
                recommendation: 'Enable if your domain is proxied through Cloudflare. Keep the token in wp-config.php so credentials never touch the database.',
                examples: [
                    {
                        label: 'Define Token in wp-config.php',
                        code: "define( 'FASTLAYER_CF_API_TOKEN', 'your-zone-cache-purge-token' );"
                    }
                ],
                tip: 'Non-blocking 3-second timeout ensures post saves never stall if Cloudflare API is slow.'
            },
            enable_varnish_addon: {
                title: optionTitles.enable_varnish_addon,
                category: 'Add-ons',
                impact: 'High Impact · Conditional',
                impactType: 'optional',
                overview: 'Sends non-blocking HTTP PURGE requests with the site Host header to your local Varnish proxy whenever FastLayer clears a page or the full cache.',
                recommendation: 'Enable only on servers running Varnish in front of Apache/Nginx.',
                examples: [
                    {
                        label: 'Default Localhost Varnish',
                        code: '127.0.0.1 (or 127.0.0.1:6081)'
                    }
                ],
                tip: 'Ensure your Varnish VCL permits PURGE requests from localhost.'
            },
            enable_speculation_rules: {
                title: optionTitles.enable_speculation_rules,
                category: 'Add-ons',
                impact: 'Medium Impact · Recommended',
                impactType: 'recommended',
                overview: 'Configures WordPress 6.8+ core Speculation Rules (or emits native <script type="speculationrules"> on earlier WP versions) using conservative prefetch by default and automatically stepping Instant Click aside.',
                recommendation: 'Keep Conservative Prefetch selected to avoid analytics double-counting; opt into Prerender only after verifying analytics behavior.',
                examples: [
                    {
                        label: 'Default Conservative Prefetch',
                        code: '{"prefetch":[{"source":"document","eagerness":"conservative"}]}'
                    }
                ],
                tip: 'Checkout, cart, my-account, admin, and logout URLs are automatically excluded.'
            },
            cache_expiration: {
                title: optionTitles.cache_expiration,
                category: 'Page Cache',
                impact: 'Safe · Configurable',
                impactType: 'safe',
                overview: 'Defines the Time-To-Live (TTL) in hours for cached HTML files. Once a cached page is older than this limit, FastLayer automatically regenerates a fresh copy on the next visit.',
                recommendation: 'Set to 10–24 hours for dynamic blogs or WooCommerce stores with nonces, or 48–168 hours for static business/portfolio websites.',
                examples: [
                    {
                        label: 'Recommended TTL Values by Site Type',
                        code: '10   /* Default: Ideal for sites with contact forms & WordPress nonces */\n24   /* Recommended: Daily refresh for blogs, news & eCommerce stores */\n168  /* 7 Days: Best for static company or brochure websites */'
                    }
                ],
                tip: 'WordPress security nonces expire after 12–24 hours. If your pages have public AJAX forms without dynamic nonce refresh, keep Cache Expiration at 10 or 12 hours.'
            },
            enable_preload: {
                title: optionTitles.enable_preload,
                category: 'Page Cache',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Automatically crawls your public URLs and XML sitemaps in lightweight background batches whenever the cache is purged, ensuring the very first human visitor always receives an instant cached HIT.',
                recommendation: 'Enable this so visitors and Googlebot never experience a slow "cold cache" first load after you publish a post or clear cache.',
                examples: [
                    {
                        label: 'Preload Discovery Order',
                        code: '1. Homepage (/)\n2. XML Sitemaps (wp-sitemap.xml / sitemap_index.xml)\n3. Published Posts, Pages & Public Custom Post Types'
                    }
                ],
                tip: 'Preloading runs in throttled background batches via WP-Cron so it will not spike CPU usage on shared hosting.'
            },
            enable_instant_click: {
                title: optionTitles.enable_instant_click,
                category: 'Speculative Loading',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Detects when a visitor hovers over an internal link (for 65ms+) or touches a link on mobile, and silently prefetches that destination page in the background before they finish clicking.',
                recommendation: 'Enable on all sites. By the time the user clicks the mouse button, the HTML is already in the browser cache—making navigation feel instantaneous (0ms perceived load).',
                examples: [
                    {
                        label: 'Automatically Protected / Ignored Links',
                        code: '/wp-admin/*\n/wp-login.php\n/cart/*\n/checkout/*\n?add-to-cart=*\n?logout=*'
                    }
                ],
                tip: 'Instant Click automatically respects the visitor\'s "Save-Data" browser header and skips external domains or action links.'
            },

            /* ===================== HTML TAB ===================== */
            enable_minify: {
                title: optionTitles.enable_minify,
                category: 'HTML Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Compresses the final HTML document before it is saved to the page cache, stripping unnecessary characters while keeping `<pre>`, `<textarea>`, and `<script>` blocks intact.',
                recommendation: 'Safe to enable on 99.9% of WordPress themes and page builders (Elementor, Divi, Bricks, Gutenberg).',
                examples: [
                    {
                        label: 'Before vs. After HTML Minification',
                        code: '<!-- Before (184 bytes) -->\n<div class="hero-section">\n    <h1>Welcome to Our Site</h1>\n</div>\n\n<!-- After (58 bytes) -->\n<div class="hero-section"><h1>Welcome to Our Site</h1></div>'
                    }
                ],
                tip: 'HTML minification runs only once when the page is cached, meaning zero extra CPU overhead on subsequent cached visits.'
            },
            enable_html_remove_comments: {
                title: optionTitles.enable_html_remove_comments,
                category: 'HTML Optimization',
                impact: 'Safe · Recommended',
                impactType: 'safe',
                overview: 'Strips developer comments (`<!-- ... -->`) left behind by themes, page builders, and plugins while preserving conditional IE comments and essential parser markers.',
                recommendation: 'Enable alongside HTML Minification to shave several kilobytes off bloated page builder templates.',
                examples: [
                    {
                        label: 'Comments Removed Automatically',
                        code: '<!-- Start Header Section -->\n<!-- Elementor Widget: Heading -->\n<!-- /Yoast SEO plugin -->'
                    }
                ],
                tip: 'If your site relies on Gutenberg block comment delimiters at runtime, keep "Preserve Gutenberg Block Comments" enabled below.'
            },
            enable_html_remove_whitespace: {
                title: optionTitles.enable_html_remove_whitespace,
                category: 'HTML Optimization',
                impact: 'Safe · Recommended',
                impactType: 'safe',
                overview: 'Collapses multiple consecutive spaces, tabs, and line breaks between HTML tags into a single space or clean tag boundary.',
                recommendation: 'Enable for smaller HTML payload size and faster GZIP/Brotli compression ratios.',
                examples: [
                    {
                        label: 'Protected Tags (Whitespace Never Altered Inside These)',
                        code: '<pre>...</pre>\n<code>...</code>\n<textarea>...</textarea>\n<script>...</script>'
                    }
                ],
                tip: 'Inline `<code>` and `<pre>` blocks are automatically isolated before whitespace collapsing so code snippets never lose formatting.'
            },
            enable_html_preserve_gutenberg_comments: {
                title: optionTitles.enable_html_preserve_gutenberg_comments,
                category: 'HTML Optimization',
                impact: 'Safe · Compatibility',
                impactType: 'safe',
                overview: 'Retains WordPress block editor markers (`<!-- wp:... -->`) when HTML comment removal is active.',
                recommendation: 'Enable if you use Full Site Editing (FSE) block themes or third-party block plugins that parse block comments on the frontend.',
                examples: [
                    {
                        label: 'Preserved Block Comment Syntax',
                        code: '<!-- wp:paragraph -->\n<p>Your block content stays intact.</p>\n<!-- /wp:paragraph -->'
                    }
                ],
                tip: 'Most classic and Elementor sites do not need Gutenberg comments on the frontend, so leaving this off saves extra bytes.'
            },

            /* ===================== CSS TAB ===================== */
            enable_minify_css: {
                title: optionTitles.enable_minify_css,
                category: 'CSS Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Strips whitespace, line breaks, and unnecessary syntax from local CSS stylesheets, rewriting relative `url(...)` paths accurately and storing the optimized version in `wp-content/cache/wp-fastlayer/min/`.',
                recommendation: 'Recommended for all sites. Directly fixes Lighthouse "Minify CSS" audit warnings.',
                examples: [
                    {
                        label: 'Before vs. After CSS Minification',
                        code: '/* Before */\n.site-header {\n    padding: 20px 0px;\n    background-color: #ffffff;\n}\n\n/* After */\n.site-header{padding:20px 0;background-color:#fff}'
                    }
                ],
                tip: 'If a specific plugin stylesheet already uses non-standard CSS hacks and breaks when minified, add its path under "Excluded CSS Files" below.'
            },
            enable_css_delivery: {
                title: optionTitles.enable_css_delivery,
                category: 'CSS Optimization',
                impact: 'High Impact · Core Web Vitals',
                impactType: 'recommended',
                overview: 'Eliminates render-blocking stylesheets by transforming `<link rel="stylesheet">` tags to load asynchronously via `preload` / `media="print" onload="this.media=\'all\'"` with a `<noscript>` fallback.',
                recommendation: 'Enable alongside Auto Critical CSS or Inline Critical CSS to eliminate the "Eliminate render-blocking resources" warning in Google PageSpeed Insights.',
                examples: [
                    {
                        label: 'How Non-Blocking CSS Delivery Rewrites Your Stylesheets',
                        code: '<link rel="preload" as="style" href="/wp-content/themes/theme/style.css">\n<link rel="stylesheet" href="/wp-content/themes/theme/style.css" media="print" onload="this.media=\'all\'">\n<noscript><link rel="stylesheet" href="/wp-content/themes/theme/style.css"></noscript>'
                    }
                ],
                tip: 'If you notice a brief Flash of Unstyled Content (FOUC) on first load, enable "Auto Critical CSS Generator" or exclude your main header stylesheet in "Excluded CSS Files".'
            },
            enable_css_remove_unused: {
                title: optionTitles.enable_css_remove_unused,
                category: 'CSS Optimization',
                impact: 'High Impact · Advanced',
                impactType: 'advanced',
                overview: 'Reduces unused CSS payload reported by Lighthouse by prioritizing critical styles and deferring or pruning non-essential rules.',
                recommendation: 'Enable when Critical CSS is configured or pair with the Smart Unused CSS Engine (RUCSS) below.',
                examples: [
                    {
                        label: 'Typical Unused CSS Sources in WordPress',
                        code: '/wp-includes/css/dist/block-library/style.min.css\n/wp-content/plugins/elementor/assets/lib/font-awesome/css/all.min.css\n/wp-content/plugins/woocommerce/assets/css/woocommerce.css'
                    }
                ],
                tip: 'Always test interactive popups, mobile menus, and sliders in an Incognito window after enabling Unused CSS removal.'
            },
            enable_smart_gutenberg_css_optimization: {
                title: optionTitles.enable_smart_gutenberg_css_optimization,
                category: 'CSS Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Automatically detects whether a page actually contains Gutenberg blocks. On pages built purely with Elementor, classic editor, or custom templates, it unloads WordPress core `wp-block-library` CSS (~110KB).',
                recommendation: 'Keep enabled on all sites—especially Elementor and WooCommerce sites where Gutenberg block styles are wasted bandwidth.',
                examples: [
                    {
                        label: 'Stylesheets Automatically Unloaded When No Blocks Are Present',
                        code: 'wp-block-library\nwp-block-library-theme\nwc-blocks-style\nglobal-styles'
                    }
                ],
                tip: 'If a page uses even a single core Gutenberg block, FastLayer automatically keeps the block library CSS active for that page.'
            },
            enable_google_fonts_display: {
                title: optionTitles.enable_google_fonts_display,
                category: 'Fonts & CSS',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Automatically appends `&display=swap` to Google Fonts stylesheet URLs (`fonts.googleapis.com/css` and `css2`) so browsers render readable system text immediately while custom fonts download.',
                recommendation: 'Enable on every site using Google Fonts. Icon fonts like Material Icons are intelligently skipped so icon ligatures never flash raw text.',
                examples: [
                    {
                        label: 'Automatic URL Transformation',
                        code: '/* Before */\nhttps://fonts.googleapis.com/css2?family=Inter:wght@400;600;700\n\n/* After */\nhttps://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap'
                    }
                ],
                tip: 'Fixes the PageSpeed audit "Ensure text remains visible during webfont load" with zero visual regressions.'
            },
            enable_css_combine: {
                title: optionTitles.enable_css_combine,
                category: 'CSS Optimization',
                impact: 'Advanced · HTTP/1.1 & Small Sites',
                impactType: 'advanced',
                overview: 'Merges multiple local CSS files with matching `media` attributes into a single combined stylesheet to reduce the total number of HTTP requests.',
                recommendation: 'On modern HTTP/2 and HTTP/3 servers, individual minified files often load fast in parallel. Enable Combine CSS if your site loads 20+ small plugin stylesheets and you want fewer requests.',
                examples: [
                    {
                        label: 'Exclude Dynamic Plugin CSS If Combining',
                        code: '/wp-content/uploads/elementor/css/(.*).css\n/wp-content/plugins/revslider/(.*).css'
                    }
                ],
                tip: 'If combining CSS changes cascade priority on a complex theme, leave Combine CSS off and keep Minify CSS + Optimize CSS Delivery enabled.'
            },
            enable_css_remove_comments: {
                title: optionTitles.enable_css_remove_comments,
                category: 'CSS Optimization',
                impact: 'Safe · Recommended',
                impactType: 'safe',
                overview: 'Removes `/* ... */` multi-line comments and license headers from processed CSS files to further shrink transfer size.',
                recommendation: 'Keep enabled whenever Minify CSS is active.',
                examples: [
                    {
                        label: 'Stripped CSS Comment Block',
                        code: '/*! Theme Name: Custom | Author: Studio */ /* Removed during minification */'
                    }
                ],
                tip: 'Completely safe for all browsers; CSS comments have no runtime effect on styling.'
            },
            enable_css_inline: {
                title: optionTitles.enable_css_inline,
                category: 'CSS Optimization',
                impact: 'High Impact · FCP & LCP',
                impactType: 'recommended',
                overview: 'Inlines essential above-the-fold styles directly into `<head>` so the browser can paint the header, navigation, and hero section without waiting for external CSS files.',
                recommendation: 'Enable together with Optimize CSS Delivery to achieve sub-second First Contentful Paint (FCP).',
                examples: [
                    {
                        label: 'Generated Head Output',
                        code: '<style id="fastlayer-critical-css">header,.site-header,.hero{display:flex;...}</style>'
                    }
                ],
                tip: 'Pair with "Auto Critical CSS Generator" or paste your own rules in "Custom Critical CSS" below.'
            },
            enable_critical_css: {
                title: optionTitles.enable_critical_css,
                category: 'CSS Optimization',
                impact: 'High Impact · Core Web Vitals',
                impactType: 'recommended',
                overview: 'Activates the Critical CSS injection pipeline so custom or auto-generated above-the-fold CSS is embedded at the top of `<head>`.',
                recommendation: 'Enable when using Optimize CSS Delivery or Remove Unused CSS.',
                examples: [
                    {
                        label: 'Minimal Above-the-Fold Critical CSS Skeleton',
                        code: ':root{--primary:#4f46e5}body{margin:0;font-family:system-ui,sans-serif}.site-header{display:flex;align-items:center;justify-content:space-between}'
                    }
                ],
                tip: 'Use the "Generate Critical CSS Sample" button below to automatically extract your homepage\'s foundational header and hero rules.'
            },
            enable_auto_critical_css: {
                title: optionTitles.enable_auto_critical_css,
                category: 'CSS Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Automatically extracts `:root` variables, `@font-face` declarations, header/navigation rules, and hero layout selectors from your active stylesheets whenever custom critical CSS is empty.',
                recommendation: 'Enable if you want zero-configuration Critical CSS without manually writing or copying CSS rules.',
                examples: [
                    {
                        label: 'Selectors Automatically Prioritized by the Generator',
                        code: ':root, html, body\nheader, .site-header, nav, .navbar\n.hero, #hero, .banner, .custom-logo\nh1, h2, .entry-title, .elementor-top-section'
                    }
                ],
                tip: 'If you also paste custom rules into "Custom Critical CSS", your custom rules take priority.'
            },
            enable_rucss: {
                title: optionTitles.enable_rucss,
                category: 'CSS Optimization',
                impact: 'High Impact · Advanced',
                impactType: 'advanced',
                overview: 'Scans the rendered HTML DOM of each page (classes, IDs, tag names, and attributes) and conservatively prunes CSS rules whose selectors do not appear anywhere in the document.',
                recommendation: 'Enable to fix the "Reduce unused CSS" audit in Google PageSpeed Insights. FastLayer\'s RUCSS engine is conservative by design—it automatically preserves `@media`, `@keyframes`, `@font-face`, and pseudo-states.',
                examples: [
                    {
                        label: 'Dynamic Classes to Preserve in RUCSS Exclusions Below',
                        code: '.is-active\n.is-open\n.elementor-sticky--active\n.swiper-slide-active'
                    }
                ],
                tip: 'If a mobile menu or modal class is added dynamically by JavaScript after click, add its class prefix into "RUCSS Exclusions" right below.'
            },
            rucss_exclusions: {
                title: optionTitles.rucss_exclusions,
                category: 'CSS Optimization',
                impact: 'Compatibility · Exclusions',
                impactType: 'safe',
                overview: 'Specifies CSS class names, IDs, or selector fragments (one per line) that should NEVER be removed by the Smart Unused CSS Engine (RUCSS), even if they are not present in the initial server-rendered HTML.',
                recommendation: 'Add classes that are injected dynamically by JavaScript on user interaction—such as mobile drawer open states, sticky headers, popups, carousels, and tooltips.',
                examples: [
                    {
                        label: 'Common JavaScript State Classes (Mobile Menus & Modals)',
                        code: '.is-active\n.is-open\n.menu-open\n.modal-open\n.show\n.active'
                    },
                    {
                        label: 'Elementor Sticky, Popup & Motion Classes',
                        code: '.elementor-sticky--active\n.elementor-sticky--effects\n.dialog-widget\n.e-animated\n.swiper-pagination-bullet-active'
                    },
                    {
                        label: 'WooCommerce Dynamic Cart & Notice Selectors',
                        code: '.woocommerce-message\n.woocommerce-error\n.added_to_cart\n.wc-block-components-notice-banner'
                    }
                ],
                tip: 'You can enter partial keywords like `swiper-` or `popup`—any CSS rule containing that fragment will be safely preserved.'
            },
            critical_css_custom: {
                title: optionTitles.critical_css_custom,
                category: 'CSS Optimization',
                impact: 'Advanced · Custom Input',
                impactType: 'safe',
                overview: 'Allows you to provide exact CSS rules to be inlined inside `<head>` for immediate above-the-fold rendering before external stylesheets finish loading.',
                recommendation: 'Click "Generate Critical CSS Sample" below to auto-populate from your homepage, or click "+ Insert into Field" on the starter snippet below.',
                examples: [
                    {
                        label: 'Universal Above-the-Fold Critical CSS Starter',
                        code: '*,*::before,*::after{box-sizing:border-box}body{margin:0;overflow-x:hidden}.site-header,header{position:relative;z-index:50}img,svg,video{max-width:100%;height:auto}'
                    }
                ],
                tip: 'Keep Custom Critical CSS under 30KB so your HTML document remains lightweight.'
            },
            exclude_css_files: {
                title: optionTitles.exclude_css_files,
                category: 'CSS Optimization',
                impact: 'Compatibility · Exclusions',
                impactType: 'safe',
                overview: 'Prevents matching CSS stylesheets from being minified, combined, or asynchronously deferred. Supports partial URL paths, filenames, domain names, and `(.*).css` wildcard patterns (one per line).',
                recommendation: 'Exclude any stylesheet that causes layout shift (CLS) when deferred, or third-party stylesheets that are already minified and dynamically generated.',
                examples: [
                    {
                        label: 'Exclude Elementor Post & Global Dynamic CSS',
                        code: '/wp-content/uploads/elementor/css/(.*).css\n/wp-content/plugins/elementor/assets/css/frontend.min.css'
                    },
                    {
                        label: 'Exclude Active Theme Main Stylesheet (Prevents Header FOUC)',
                        code: '/wp-content/themes/(.*)/style.css\n/wp-content/themes/astra/assets/css/(.*).css\n/wp-content/themes/generatepress/assets/css/(.*).css'
                    },
                    {
                        label: 'Exclude WooCommerce & Slider Revolution Stylesheets',
                        code: '/wp-content/plugins/woocommerce/assets/css/(.*).css\n/wp-content/plugins/revslider/public/assets/css/(.*).css\ndashicons.min.css'
                    }
                ],
                tip: 'Click "+ Insert into Field" on any example above to add those exclusions directly into your textarea!'
            },

            /* ===================== FONTS TAB ===================== */
            enable_google_fonts_preconnect: {
                title: optionTitles.enable_google_fonts_preconnect,
                category: 'Fonts & Typography',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Injects `<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>` and `https://fonts.googleapis.com` at the top of `<head>` so the browser completes DNS lookup, TCP handshake, and TLS negotiation before parsing CSS.',
                recommendation: 'Keep enabled whenever your theme or page builder loads fonts from Google Fonts. Saves 100ms–300ms on mobile 4G connections.',
                examples: [
                    {
                        label: 'Injected Resource Hints in <head>',
                        code: '<link rel="preconnect" href="https://fonts.googleapis.com">\n<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
                    }
                ],
                tip: 'Google PageSpeed Insights specifically checks for `crossorigin` on `fonts.gstatic.com`—FastLayer includes it automatically.'
            },
            enable_elementor_icon_font_swap: {
                title: optionTitles.enable_elementor_icon_font_swap,
                category: 'Fonts & Typography',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Rewrites `@font-face` declarations inside Elementor\'s `fontawesome.min.css`, `solid.min.css`, `brands.min.css`, and `eicons.min.css` from `font-display: auto/block` to `font-display: swap`.',
                recommendation: 'Essential for all Elementor websites to pass Lighthouse\'s "Ensure text remains visible during webfont load" audit.',
                examples: [
                    {
                        label: 'Icon Fonts Automatically Patched by FastLayer',
                        code: 'fa-solid-900.woff2   (Font Awesome Solid)\nfa-brands-400.woff2  (Font Awesome Brands)\nfa-regular-400.woff2 (Font Awesome Regular)\neicons.woff2         (Elementor Core Icons)'
                    }
                ],
                tip: 'For even better performance in Elementor, enable Elementor -> Settings -> Features -> "Inline Font Icons".'
            },
            enable_local_font_display_swap: {
                title: optionTitles.enable_local_font_display_swap,
                category: 'Fonts & Typography',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Scans all inline `<style>` blocks and local CSS files on your site, automatically adding `font-display: swap;` to any custom `@font-face` rule that is missing a `font-display` property.',
                recommendation: 'Enable on all sites using self-hosted custom fonts (`.woff2` / `.ttf` uploaded to Elementor Custom Fonts or theme folders).',
                examples: [
                    {
                        label: 'Automatic @font-face Enhancement',
                        code: '@font-face {\n  font-family: "Plus Jakarta Sans";\n  src: url("/wp-content/uploads/fonts/jakarta.woff2") format("woff2");\n  font-display: swap; /* <-- Injected automatically by FastLayer */\n}'
                    }
                ],
                tip: 'Prevents the "Flash of Invisible Text" (FOIT) where browsers hide headings for up to 3 seconds on slow mobile connections.'
            },
            enable_preload_fonts: {
                title: optionTitles.enable_preload_fonts,
                category: 'Fonts & Typography',
                impact: 'High Impact · Core Web Vitals',
                impactType: 'recommended',
                overview: 'Outputs `<link rel="preload" as="font" type="font/woff2" crossorigin>` tags in `<head>` for every font URL listed in the box below, forcing the browser to download critical fonts immediately alongside the HTML.',
                recommendation: 'Enable and preload your primary heading/body `.woff2` font files (1 to 3 fonts maximum) to eliminate font discovery latency.',
                examples: [
                    {
                        label: 'Generated Preload Tag in Document <head>',
                        code: '<link rel="preload" href="/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-solid-900.woff2" as="font" type="font/woff2" crossorigin>'
                    }
                ],
                tip: 'Only preload fonts that are actually used above the fold. Preloading more than 4 font files can compete with your LCP hero image for bandwidth.'
            },
            preload_fonts_list: {
                title: optionTitles.preload_fonts_list,
                category: 'Fonts & Typography',
                impact: 'High Impact · Custom Input',
                impactType: 'recommended',
                overview: 'List the root-relative paths or full URLs of your critical above-the-fold `.woff2` (or `.woff` / `.ttf`) font files, one per line. FastLayer validates each URL and injects proper `as="font" crossorigin` preload tags.',
                recommendation: 'Copy the `.woff2` URLs flagged under "Preload key requests" or "Critical Request Chains" in your Google PageSpeed Insights report.',
                examples: [
                    {
                        label: 'Elementor Font Awesome & Eicons Webfonts',
                        code: '/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-solid-900.woff2\n/wp-content/plugins/elementor/assets/lib/font-awesome/webfonts/fa-brands-400.woff2\n/wp-content/plugins/elementor/assets/lib/eicons/fonts/eicons.woff2'
                    },
                    {
                        label: 'Self-Hosted Theme / Custom Uploaded Fonts (.woff2)',
                        code: '/wp-content/uploads/2026/01/Inter-Regular.woff2\n/wp-content/uploads/2026/01/Inter-Bold.woff2'
                    }
                ],
                tip: 'Always prefer `.woff2` files over `.ttf` or `.otf`—WOFF2 is 30%+ smaller and supported by all modern browsers.'
            },
            enable_disable_dashicons: {
                title: optionTitles.enable_disable_dashicons,
                category: 'Fonts & Typography',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Dequeues `dashicons.min.css` (~35KB CSS + embedded font) on the public frontend for logged-out visitors while keeping it active inside `/wp-admin/` and whenever the WordPress admin bar is visible.',
                recommendation: 'Enable unless your theme or a frontend membership plugin explicitly uses `dashicons-*` icons on public pages.',
                examples: [
                    {
                        label: 'Asset Removed for Logged-Out Visitors',
                        code: '/wp-includes/css/dashicons.min.css (Saves 1 HTTP request & ~35KB)'
                    }
                ],
                tip: 'If a star-rating or social share widget disappears when logged out, simply toggle this option off.'
            },

            /* ===================== JS TAB ===================== */
            enable_minify_js: {
                title: optionTitles.enable_minify_js,
                category: 'JavaScript Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Strips comments, unnecessary whitespace, and formatting from local `.js` files, caching the compressed scripts in `wp-content/cache/wp-fastlayer/min/` for faster download and parsing.',
                recommendation: 'Enable on all sites. Already-minified files (`*.min.js`) are handled safely with zero double-minification corruption.',
                examples: [
                    {
                        label: 'Before vs. After JS Minification',
                        code: '// Before\nfunction initHeaderMenu( el ) {\n    if ( ! el ) {\n        return false;\n    }\n    el.classList.add( "is-ready" );\n}\n\n// After\nfunction initHeaderMenu(el){if(!el){return false;}el.classList.add("is-ready");}'
                    }
                ],
                tip: 'If a custom script fails after minification due to missing semicolons, add its path in "Excluded JavaScript Files" below.'
            },
            exclude_js_files: {
                title: optionTitles.exclude_js_files,
                category: 'JavaScript Optimization',
                impact: 'Compatibility · Exclusions',
                impactType: 'safe',
                overview: 'Scripts matching these URLs, paths, or `(.*).js` wildcards (one per line) will bypass JavaScript minification and combination entirely.',
                recommendation: 'Use this if a specific plugin script (such as a complex payment gateway SDK, map widget, or custom animation bundle) shows a console syntax error when minified.',
                examples: [
                    {
                        label: 'Exclude Core jQuery & WordPress Interactivity Scripts',
                        code: '/wp-includes/js/jquery/jquery.min.js\n/wp-includes/js/jquery/jquery-migrate.min.js\n/wp-includes/js/dist/(.*).js'
                    },
                    {
                        label: 'Exclude WooCommerce Checkout & Payment Gateway SDKs',
                        code: 'js.stripe.com\npaypal.com\ncheckout.razorpay.com\n/wp-content/plugins/woocommerce/assets/js/frontend/checkout.min.js'
                    },
                    {
                        label: 'Exclude Page Builder & Slider Scripts',
                        code: '/wp-content/plugins/elementor/assets/js/(.*).js\n/wp-content/plugins/revslider/public/assets/js/(.*).js'
                    }
                ],
                tip: 'Click "+ Insert into Field" on any card above to append those exclusions directly into the box!'
            },
            enable_js_combine: {
                title: optionTitles.enable_js_combine,
                category: 'JavaScript Optimization',
                impact: 'Advanced · Caution',
                impactType: 'advanced',
                overview: 'Concatenates multiple local JavaScript files into a single combined bundle to reduce HTTP requests.',
                recommendation: 'Keep disabled when "Defer JavaScript Loading" or "Smart JS Delay" is active. Modern HTTP/2 & HTTP/3 servers load smaller modular scripts faster and more reliably in parallel.',
                examples: [
                    {
                        label: 'Best Practice Configuration',
                        code: 'Minify JavaScript Files:   ON\nCombine JavaScript Files:  OFF (Recommended for HTTP/2 + HTTP/3)\nDefer JavaScript Loading:  ON\nEnable Smart JS Delay:     ON'
                    }
                ],
                tip: 'FastLayer automatically disables JS Combine when Defer JS is enabled to prevent dependency order conflicts.'
            },
            enable_js_remove_comments: {
                title: optionTitles.enable_js_remove_comments,
                category: 'JavaScript Optimization',
                impact: 'Safe · Recommended',
                impactType: 'safe',
                overview: 'Strips single-line (`//`) and multi-line (`/* ... */`) developer comments from JavaScript files during minification.',
                recommendation: 'Enable alongside Minify JavaScript Files to reduce script size.',
                examples: [
                    {
                        label: 'Removed Comment Syntax',
                        code: '/* Preserve runtime code, strip developer notes & banners */'
                    }
                ],
                tip: 'URLs containing `http://` or `https://` inside strings are safely protected and never mistaken for `//` comments.'
            },
            enable_js_defer: {
                title: optionTitles.enable_js_defer,
                category: 'JavaScript Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Adds the `defer` attribute to eligible `<script>` tags so the browser downloads scripts in parallel without pausing HTML parsing, then executes them in exact order right before `DOMContentLoaded`.',
                recommendation: 'Strongly recommended for virtually all WordPress sites. Directly resolves the "Eliminate render-blocking resources" Lighthouse warning for JavaScript.',
                examples: [
                    {
                        label: 'How Defer Rewrites Render-Blocking Script Tags',
                        code: '<!-- Before (Blocks HTML Parser) -->\n<script src="/wp-content/themes/theme/assets/main.js"></script>\n\n<!-- After (Non-Blocking, Preserves Execution Order) -->\n<script src="/wp-content/themes/theme/assets/main.js" defer></script>'
                    }
                ],
                tip: 'If an inline script on your page calls `jQuery(...)` immediately before deferred scripts run, add `jquery.min.js` to "Excluded JavaScript Files (Defer)" below or enable "Safe Mode".'
            },
            enable_js_async: {
                title: optionTitles.enable_js_async,
                category: 'JavaScript Optimization',
                impact: 'Advanced · Optional',
                impactType: 'advanced',
                overview: 'Applies `async` loading to eligible standalone scripts so they execute as soon as they finish downloading.',
                recommendation: 'For most WordPress themes, "Defer JavaScript Loading" + "Smart JS Delay" is safer than `async` because `defer` guarantees scripts execute in dependency order (e.g., jQuery before plugins).',
                examples: [
                    {
                        label: 'Defer vs. Async Behavior',
                        code: 'defer -> Downloads in parallel, executes in exact DOM order after HTML parse.\nasync -> Downloads in parallel, executes immediately whenever download finishes.'
                    }
                ],
                tip: 'Leave Async OFF if you already use Defer JavaScript Loading + Smart JS Delay.'
            },
            exclude_js_defer: {
                title: optionTitles.exclude_js_defer,
                category: 'JavaScript Optimization',
                impact: 'Compatibility · Exclusions',
                impactType: 'safe',
                overview: 'Scripts matching these URLs, filenames, or keywords (one per line) will NOT receive `defer` or `async` attributes, ensuring they execute synchronously in their original position.',
                recommendation: 'Exclude `jquery.min.js` if your theme outputs unguarded inline jQuery scripts inside `<body>`, or exclude above-the-fold hero sliders that must initialize before first paint.',
                examples: [
                    {
                        label: 'Core jQuery & jQuery Migrate (Fixes "jQuery is not defined" Errors)',
                        code: '/wp-includes/js/jquery/jquery.min.js\n/wp-includes/js/jquery/jquery-migrate.min.js\njquery.js'
                    },
                    {
                        label: 'WordPress Core Hooks & i18n Dependencies (Required by WooCommerce/Blocks)',
                        code: '/wp-includes/js/dist/hooks.min.js\n/wp-includes/js/dist/i18n.min.js\n/wp-includes/js/plupload/'
                    },
                    {
                        label: 'Above-the-Fold Hero Sliders & Critical Captcha Scripts',
                        code: 'revslider\nrs6.min.js\nrbtools.min.js\nrecaptcha\nturnstile'
                    }
                ],
                tip: 'Click "+ Insert into Field" on any example above to add those compatibility exclusions with 1 click!'
            },
            enable_js_safe_mode: {
                title: optionTitles.enable_js_safe_mode,
                category: 'JavaScript Optimization',
                impact: 'Safe · Compatibility',
                impactType: 'safe',
                overview: 'Protects core jQuery, WordPress `/wp-includes/` scripts, and essential internal dependencies from being deferred or delayed, while still optimizing non-critical third-party scripts.',
                recommendation: 'Enable Safe Mode if you use legacy themes or plugins that break when jQuery or internal scripts are deferred.',
                examples: [
                    {
                        label: 'Automatically Protected in Safe Mode',
                        code: 'jquery-core (jquery.min.js)\njquery-migrate\nwp-hooks / wp-i18n / wp-api-fetch\nInternal theme initialization scripts'
                    }
                ],
                tip: 'For maximum PageSpeed scores (95–100), try keeping Safe Mode OFF and using targeted exclusions in "Smart Delay Exclusions" instead.'
            },
            enable_js_smart_delay: {
                title: optionTitles.enable_js_smart_delay,
                category: 'JavaScript Optimization',
                impact: 'Maximum Speed · Recommended',
                impactType: 'recommended',
                overview: 'Delays non-critical JavaScript (analytics, pixels, chat widgets, social embeds, and below-the-fold scripts) until the first user interaction (`mousemove`, `scroll`, `touchstart`, `keydown`, `click`) or until the fallback timeout expires.',
                recommendation: 'This is the #1 setting for slashing Total Blocking Time (TBT) to 0ms and jumping from a 65 to 98+ Mobile PageSpeed score. Elementor core, WooCommerce cart/checkout, and navigation menus remain automatically protected.',
                examples: [
                    {
                        label: 'How Smart JS Delay Holds & Restores Non-Critical Scripts',
                        code: '<!-- Initial HTML Load (0ms Main-Thread Blocking) -->\n<script type="fastlayer-delay-script" data-fastlayer-src="https://www.googletagmanager.com/gtag/js"></script>\n\n<!-- Restored Instantly on First Scroll / Touch / Mouse Move -->\n<script src="https://www.googletagmanager.com/gtag/js"></script>'
                    }
                ],
                tip: 'If a header mobile menu, hero slider, or dark-mode toggle needs two clicks to open on mobile, add its script keyword to "Smart Delay Exclusions" below!'
            },
            smart_js_delay_timeout: {
                title: optionTitles.smart_js_delay_timeout,
                category: 'JavaScript Optimization',
                impact: 'Safe · Configurable',
                impactType: 'safe',
                overview: 'Specifies the maximum time in milliseconds to wait before automatically executing delayed scripts even if the visitor has not scrolled, touched, or moved the mouse yet.',
                recommendation: '6000ms (6 seconds) is the sweet spot: Lighthouse finishes measuring Total Blocking Time (TBT), and analytics/chat widgets still load automatically for idle readers.',
                examples: [
                    {
                        label: 'Recommended Timeout Values',
                        code: '5000  /* 5 Seconds: Fast fallback for analytics-heavy marketing sites */\n6000  /* 6 Seconds (Default): Optimal balance for Lighthouse 100 & UX */\n8000  /* 8 Seconds: Maximum TBT protection on heavy 3rd-party pages */'
                    }
                ],
                tip: 'Keep the timeout between 4000ms and 8000ms so analytics tags still record visits from users who land on a page and read without scrolling immediately.'
            },
            smart_js_delay_exclusions: {
                title: optionTitles.smart_js_delay_exclusions,
                category: 'JavaScript Optimization',
                impact: 'Compatibility · Exclusions',
                impactType: 'safe',
                overview: 'One pattern per line. Any script matching a URL keyword, script handle (`handle:keyword`), inline script content, or regex (`regex:/pattern/i`) will execute immediately on page load instead of waiting for user interaction.',
                recommendation: 'Add exclusions here for any script that controls above-the-fold visual elements: mobile hamburger menus, hero carousels (Swiper/Slick/Revolution Slider), Lottie animations, or cookie consent banners.',
                examples: [
                    {
                        label: 'Elementor, Swiper & Above-the-Fold Sliders',
                        code: 'elementor-frontend\nswiper\nslick\nrevslider\nlottie'
                    },
                    {
                        label: 'Theme Navigation Menus & Header Search (Astra, GeneratePress, Kadence, Flatsome)',
                        code: 'handle:astra-theme-js\nhandle:generate-menu\nhandle:kadence-navigation\nflatsome\nmobile-menu'
                    },
                    {
                        label: 'Analytics, GTM, Cookie Consent & Payment Gateways (Regex & Keywords)',
                        code: 'regex:/gtag|googletagmanager|analytics/i\ncomplianz\ncookieyes\nstripe\nrazorpay'
                    }
                ],
                tip: 'Click "+ Insert into Field" on any example card above to instantly add those patterns to your Smart Delay Exclusions!'
            },
            enable_js_smart_delay_debug: {
                title: optionTitles.enable_js_smart_delay_debug,
                category: 'JavaScript Optimization',
                impact: 'Developer Tool · Diagnostics',
                impactType: 'advanced',
                overview: 'Outputs detailed `[WP FastLayer Delay]` logs in your browser\'s DevTools Console showing every script that was delayed, which exclusions matched, and the exact millisecond when scripts were restored.',
                recommendation: 'Enable temporarily while tuning "Smart Delay Exclusions", then turn off once your site is verified.',
                examples: [
                    {
                        label: 'Sample Browser Console Output (F12 -> Console)',
                        code: '[WP FastLayer Delay] Delayed 14 scripts. Waiting for interaction or 6000ms timeout.\n[WP FastLayer Delay] Excluded script (matched "swiper"): /assets/js/swiper.min.js\n[WP FastLayer Delay] Triggered by "scroll" at 412ms -> Restoring 14 scripts sequentially.'
                    }
                ],
                tip: 'Open Chrome DevTools (`F12` -> Console) and filter by `FastLayer` to see exactly which script handle to exclude if a widget is delayed.'
            },

            /* ===================== MEDIA TAB ===================== */
            enable_webp: {
                title: optionTitles.enable_webp,
                category: 'Media Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Automatically generates next-gen `.webp` copies of JPEG and PNG images upon upload (using GD or Imagick) and serves them transparently via `<picture>` tags or `.htaccess` content negotiation.',
                recommendation: 'Enable on all sites (unless ImageKit CDN is already handling format conversion). WebP reduces image weight by 35%–70% with virtually identical visual quality.',
                examples: [
                    {
                        label: 'Automatic WebP Path Mapping',
                        code: 'Original: /wp-content/uploads/2026/10/hero-banner.jpg (420 KB)\nWebP:     /wp-content/uploads/2026/10/hero-banner.webp (98 KB — 76% smaller)'
                    }
                ],
                tip: 'After enabling, scroll down to "Bulk WebP Generation" to convert your existing Media Library images in safe background batches.'
            },
            enable_image_delivery: {
                title: optionTitles.enable_image_delivery,
                category: 'Media Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Optimizes front-end `<img>` tags by adding missing `width` and `height` attributes (preventing Cumulative Layout Shift / CLS), `decoding="async"`, and responsive WebP `srcset` delivery.',
                recommendation: 'Keep enabled on all sites to pass Lighthouse "Use efficient image formats" and "Image elements have explicit width and height" audits.',
                examples: [
                    {
                        label: 'Enhanced Image Markup Output',
                        code: '<img src="hero.webp" width="1200" height="630" decoding="async" srcset="hero-768x403.webp 768w, hero.webp 1200w" sizes="(max-width: 1200px) 100vw, 1200px">'
                    }
                ],
                tip: 'Explicit `width` and `height` attributes allow the browser to reserve the exact aspect-ratio box before the image loads, eliminating layout jumps.'
            },
            webp_quality: {
                title: optionTitles.webp_quality,
                category: 'Media Optimization',
                impact: 'Safe · Configurable',
                impactType: 'safe',
                overview: 'Controls the compression quality factor (50 to 100) used when generating local `.webp` image files via PHP GD or Imagick.',
                recommendation: '75–82 is the industry standard sweet spot. Quality 80 delivers visually lossless images at less than half the file size of quality 95.',
                examples: [
                    {
                        label: 'Recommended Quality Settings by Use Case',
                        code: '75  /* Maximum speed for blogs, news & high-volume eCommerce catalogs */\n80  /* Default: Best balance of crisp detail and small file size */\n88  /* Photography portfolios & high-detail product zoom galleries */'
                    }
                ],
                tip: 'PageSpeed Insights tests images against a quality-85 benchmark—setting WebP Quality to 80 guarantees you pass Google\'s compression audit.'
            },
            enable_progressive_image_loading: {
                title: optionTitles.enable_progressive_image_loading,
                category: 'Media Optimization',
                impact: 'Visual Polish · Optional',
                impactType: 'safe',
                overview: 'Displays ultra-lightweight blurred Low-Quality Image Placeholders (LQIP) that smoothly fade into the full-resolution image once downloaded, similar to Medium and Apple product pages.',
                recommendation: 'Enable if you want a premium blur-up reveal transition as visitors scroll down image-heavy pages.',
                examples: [
                    {
                        label: 'LQIP Blur-Up Transition Flow',
                        code: '1. Instant (<1KB) blurred WebP preview renders immediately.\n2. Full-res WebP downloads in the background as viewport approaches.\n3. Smooth 250ms CSS opacity fade swaps preview -> crisp image.'
                    }
                ],
                tip: 'Your primary above-the-fold LCP image is automatically excluded from LQIP placeholders so it paints at 100% sharpness immediately.'
            },
            enable_lqip_placeholders: {
                title: optionTitles.enable_lqip_placeholders,
                category: 'Media Optimization',
                impact: 'Safe · Recommended with LQIP',
                impactType: 'safe',
                overview: 'Generates tiny (20px–80px wide, <1KB) WebP thumbnail placeholders during image uploads and bulk WebP conversion runs.',
                recommendation: 'Keep enabled if you use Progressive Image Loading.',
                examples: [
                    {
                        label: 'Generated Placeholder File Size',
                        code: 'hero-banner-lqip.webp -> 40x21px, Quality 25 (~480 bytes)'
                    }
                ],
                tip: 'Placeholders take virtually zero disk space (<1KB per image).'
            },
            lqip_width: {
                title: optionTitles.lqip_width,
                category: 'Media Optimization',
                impact: 'Safe · Configurable',
                impactType: 'safe',
                overview: 'Sets the horizontal pixel width of generated Low-Quality Image Placeholders (between 20px and 80px).',
                recommendation: '40px is recommended—small enough to stay under 500 bytes while preserving accurate color gradients.',
                examples: [
                    {
                        label: 'Recommended LQIP Widths',
                        code: '30  /* Ultra-compact (<350 bytes) */\n40  /* Default: Crisp color silhouettes */\n60  /* Higher detail preview for large hero cards */'
                    }
                ],
                tip: 'Changes apply to newly uploaded or bulk-regenerated images.'
            },
            lqip_quality: {
                title: optionTitles.lqip_quality,
                category: 'Media Optimization',
                impact: 'Safe · Configurable',
                impactType: 'safe',
                overview: 'Sets the WebP compression quality (1 to 50) for LQIP preview thumbnails.',
                recommendation: 'Keep at 20–25. Since a CSS Gaussian blur is applied over the placeholder, higher quality numbers only add bytes without changing visual appearance.',
                examples: [
                    {
                        label: 'Recommended Setting',
                        code: '25 /* Default optimal LQIP compression quality */'
                    }
                ],
                tip: 'Lower values keep inline or preloaded placeholders tiny.'
            },
            lqip_blur_intensity: {
                title: optionTitles.lqip_blur_intensity,
                category: 'Media Optimization',
                impact: 'Safe · Visual Tuning',
                impactType: 'safe',
                overview: 'Controls the CSS `filter: blur(Npx)` radius applied to the low-resolution placeholder before the full image finishes loading.',
                recommendation: '16–24px produces a smooth, artifact-free frosted glass effect.',
                examples: [
                    {
                        label: 'CSS Filter Applied During Load',
                        code: 'filter: blur(20px); transform: scale(1.05);'
                    }
                ],
                tip: 'Set to `0` if you prefer a pixelated retro-reveal without Gaussian blur.'
            },
            lqip_fade_duration: {
                title: optionTitles.lqip_fade_duration,
                category: 'Media Optimization',
                impact: 'Safe · Visual Tuning',
                impactType: 'safe',
                overview: 'Defines the CSS transition time in milliseconds (0ms to 1000ms) when cross-fading from the blurred LQIP preview to the final crisp image.',
                recommendation: '200ms–300ms feels snappy and responsive without making the page feel slow.',
                examples: [
                    {
                        label: 'Recommended Fade Timings',
                        code: '150 /* Snappy instant feel */\n250 /* Default smooth cross-fade */\n400 /* Soft magazine-style reveal */'
                    }
                ],
                tip: 'Set to `0` for an instant swap with no fade animation.'
            },
            enable_smart_lcp_optimization: {
                title: optionTitles.enable_smart_lcp_optimization,
                category: 'Core Web Vitals · LCP',
                impact: 'Maximum Impact · Recommended',
                impactType: 'recommended',
                overview: 'Automatically analyzes the top of each page\'s HTML to detect your primary Largest Contentful Paint (LCP) image (such as a featured post image, WooCommerce product photo, or hero banner), strips `loading="lazy"`, and adds `fetchpriority="high" loading="eager" decoding="async"`.',
                recommendation: 'Always keep this enabled! Lazy-loading the main above-the-fold image is the #1 cause of poor LCP scores (>2.5s) in WordPress.',
                examples: [
                    {
                        label: 'How Smart LCP Rewrites Your Primary Above-the-Fold Image',
                        code: '<!-- Before (Hurts LCP Score by Delaying Hero Image) -->\n<img src="hero.webp" loading="lazy" class="wp-post-image">\n\n<!-- After (Prioritized by Browser Network Scheduler) -->\n<img src="hero.webp" loading="eager" fetchpriority="high" decoding="async" class="wp-post-image">'
                    }
                ],
                tip: 'Logos, avatars, and tiny icons (<100px) are automatically ignored so only the true large hero/featured image gets `fetchpriority="high"`.'
            },
            enable_lcp_preload: {
                title: optionTitles.enable_lcp_preload,
                category: 'Core Web Vitals · LCP',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Injects a `<link rel="preload" as="image" fetchpriority="high">` tag into `<head>` for the single detected primary LCP image (including responsive `imagesrcset` and `imagesizes` when available).',
                recommendation: 'Enable alongside Smart LCP Optimization so the browser starts downloading the hero image before it even reaches `<body>`.',
                examples: [
                    {
                        label: 'Injected Head Preload Hint',
                        code: '<link rel="preload" as="image" href="https://yourdomain.com/wp-content/uploads/hero.webp" fetchpriority="high">'
                    }
                ],
                tip: 'FastLayer guarantees at most ONE LCP image preload per page so bandwidth is never diluted.'
            },
            enable_lcp_hero_background: {
                title: optionTitles.enable_lcp_hero_background,
                category: 'Core Web Vitals · LCP',
                impact: 'High Impact · Elementor & Builders',
                impactType: 'recommended',
                overview: 'Detects CSS `background-image: url(...)` on top-of-page hero containers and Elementor sections when no large `<img>` element is present above the fold, and preloads that background image in `<head>`.',
                recommendation: 'Essential for Elementor, Divi, and Gutenberg Cover blocks where the hero banner is set as a section background image instead of an `<img>` widget.',
                examples: [
                    {
                        label: 'Detected Hero Background Patterns',
                        code: '<section class="elementor-top-section" style="background-image: url(\'https://yourdomain.com/uploads/hero-bg.webp\')">'
                    }
                ],
                tip: 'Background images hidden inside CSS files are normally discovered very late by the browser; preloading them in `<head>` often cuts LCP by 800ms–1,500ms!'
            },
            enable_lcp_debug_mode: {
                title: optionTitles.enable_lcp_debug_mode,
                category: 'Core Web Vitals · Diagnostics',
                impact: 'Developer Tool · Diagnostics',
                impactType: 'advanced',
                overview: 'Records the last detected LCP image URL, preload status, and ImageKit rewrite details into the "Smart LCP Last Detection Report" table on this screen and logs `[WP FastLayer LCP]` entries.',
                recommendation: 'Enable briefly to verify which image FastLayer selected as your homepage LCP element, then turn off.',
                examples: [
                    {
                        label: 'Diagnostic Fields Recorded',
                        code: 'Detected LCP Asset: /wp-content/uploads/2026/10/hero.webp\nPreload Applied:    yes\nEager Applied:      yes'
                    }
                ],
                tip: 'After enabling, visit your homepage once in an Incognito window and refresh this Media settings tab to see the full detection report table.'
            },
            enable_bulk_webp_generation: {
                title: optionTitles.enable_bulk_webp_generation,
                category: 'Media Optimization',
                impact: 'Safe · Recommended',
                impactType: 'safe',
                overview: 'Enables the batch WebP converter tool on this screen so you can convert all existing JPEG/PNG attachments in your WordPress Media Library into `.webp` files.',
                recommendation: 'Keep enabled if you serve images from your local server. You can turn this off if you use ImageKit CDN (which converts images to WebP/AVIF on the fly at the edge).',
                examples: [
                    {
                        label: 'Safe Resumable Batch Architecture',
                        code: 'Processes 20 attachments per AJAX batch -> Saves progress automatically -> Can be paused or resumed anytime.'
                    }
                ],
                tip: 'Original `.jpg` and `.png` files are never deleted—FastLayer creates sibling `.webp` files right next to them.'
            },
            enable_lazyload: {
                title: optionTitles.enable_lazyload,
                category: 'Media Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Defers loading of offscreen below-the-fold images until the visitor scrolls near them, drastically reducing initial page weight and network contention.',
                recommendation: 'Enable on all sites. When combined with "Smart LCP Optimization", below-the-fold images lazy-load while your top hero image loads eagerly at high priority.',
                examples: [
                    {
                        label: 'How To Exclude a Specific Image from Lazy Load (Class or Attribute)',
                        code: '<!-- Add class "no-lazy", "skip-lazy", or loading="eager" -->\n<img src="banner.jpg" class="no-lazy" alt="Instant Load Banner">'
                    }
                ],
                tip: 'FastLayer automatically skips lazy-loading on images that have `no-lazy`, `skip-lazy`, `eager`, or `data-no-lazy` attributes.'
            },
            enable_lazyload_iframes: {
                title: optionTitles.enable_lazyload_iframes,
                category: 'Media Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Delays loading of heavy embedded `<iframe>` elements (YouTube videos, Vimeo players, Google Maps, Calendly embeds) until they scroll into view.',
                recommendation: 'Strongly recommended if any page embeds YouTube or Google Maps—a single YouTube iframe normally pulls in 800KB+ of third-party JS before the user even presses play.',
                examples: [
                    {
                        label: 'Embedded Iframes Automatically Optimized',
                        code: '<iframe src="https://www.youtube.com/embed/..." loading="lazy"></iframe>\n<iframe src="https://www.google.com/maps/embed?..." loading="lazy"></iframe>'
                    }
                ],
                tip: 'Replaces heavy initial iframe network requests with native/intersection lazy loading.'
            },
            enable_lazyload_videos: {
                title: optionTitles.enable_lazyload_videos,
                category: 'Media Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Optimizes HTML5 `<video>` tags by setting `preload="none"` and deferring video stream fetching until the video enters the viewport.',
                recommendation: 'Enable on pages with below-the-fold product demo or background `<video>` elements.',
                examples: [
                    {
                        label: 'Optimized HTML5 Video Tag',
                        code: '<video preload="none" playsinline muted loop data-fastlayer-lazy-video="1">...</video>'
                    }
                ],
                tip: 'Saves megabytes of initial cellular data for mobile visitors.'
            },

            /* ===================== CDN TAB ===================== */
            enable_cdn: {
                title: optionTitles.enable_cdn,
                category: 'CDN & Edge Delivery',
                impact: 'High Impact · Global Speed',
                impactType: 'recommended',
                overview: 'Rewrites internal static asset URLs (`/wp-content/themes/`, `/wp-content/plugins/`, `/wp-includes/` CSS, JS, and fonts) to load from your Pull Zone CDN hostname entered below.',
                recommendation: 'Enable if you have configured a Pull CDN such as BunnyCDN, CloudFront, KeyCDN, or a custom CDN CNAME.',
                examples: [
                    {
                        label: 'Static Asset URL Rewrite Example',
                        code: 'Original:  https://yourdomain.com/wp-content/themes/astra/style.min.css\nRewritten: https://cdn.yourdomain.com/wp-content/themes/astra/style.min.css'
                    }
                ],
                tip: 'If you use Cloudflare full-domain proxy (Orange Cloud on your root domain), you do not need a separate CDN CNAME here unless you use a dedicated static subdomain.'
            },
            cdn_cname: {
                title: optionTitles.cdn_cname,
                category: 'CDN & Edge Delivery',
                impact: 'Custom Input · CDN Endpoint',
                impactType: 'safe',
                overview: 'The full base URL (including `https://`) of your Pull Zone CDN hostname that mirrors your WordPress installation.',
                recommendation: 'Enter a clean root URL without a trailing slash (e.g., `https://cdn.yourdomain.com` or `https://yourzone.b-cdn.net`).',
                examples: [
                    {
                        label: 'Custom CNAME Subdomain',
                        code: 'https://cdn.yourdomain.com'
                    },
                    {
                        label: 'BunnyCDN Pull Zone Hostname',
                        code: 'https://fastlayer-zone.b-cdn.net'
                    },
                    {
                        label: 'Amazon CloudFront Distribution URL',
                        code: 'https://d111111abcdef8.cloudfront.net'
                    }
                ],
                tip: 'Click "+ Insert into Field" on a template above, replace with your real hostname, and verify that opening a CSS file on that hostname returns HTTP 200.'
            },
            enable_imagekit_cdn: {
                title: optionTitles.enable_imagekit_cdn,
                category: 'ImageKit Real-Time CDN',
                impact: 'Maximum Media Speed · Recommended',
                impactType: 'recommended',
                overview: 'Routes all WordPress media images (`<img>`, `srcset`, LCP preloads, and CSS backgrounds) through ImageKit\'s global edge network with real-time AVIF/WebP conversion, `q-auto` compression, and responsive width resizing.',
                recommendation: 'Highly recommended! ImageKit\'s free tier includes 20GB/month of global edge bandwidth and offloads 100% of image resizing and AVIF/WebP encoding from your WordPress server.',
                examples: [
                    {
                        label: 'Automatic Real-Time ImageKit Transformation URL',
                        code: 'Original:  https://yourdomain.com/wp-content/uploads/2026/10/product.jpg\nImageKit:  https://ik.imagekit.io/your_id/wp-content/uploads/2026/10/product.jpg?tr=w-800,q-auto,f-auto'
                    }
                ],
                tip: 'When ImageKit CDN is active, FastLayer automatically coordinates local WebP rules so images are never double-processed.'
            },
            imagekit_endpoint: {
                title: optionTitles.imagekit_endpoint,
                category: 'ImageKit Real-Time CDN',
                impact: 'Required for ImageKit',
                impactType: 'recommended',
                overview: 'Your unique ImageKit URL Endpoint found in your ImageKit Dashboard under Developer Options / URL Endpoints.',
                recommendation: 'Sign up at imagekit.io, connect your WordPress site domain (`https://yourdomain.com`) as a Web Folder Origin, and paste your endpoint URL here.',
                examples: [
                    {
                        label: 'Standard ImageKit Endpoint Format',
                        code: 'https://ik.imagekit.io/your_endpoint_id'
                    }
                ],
                tip: 'After saving your endpoint, click the "Test CDN URL" button on this screen to verify a live HTTP 200 connection with ImageKit edge servers.'
            },
            imagekit_origin_path_mode: {
                title: optionTitles.imagekit_origin_path_mode,
                category: 'ImageKit Real-Time CDN',
                impact: 'Configuration · Origin Mapping',
                impactType: 'safe',
                overview: 'Controls whether FastLayer includes `/wp-content/uploads/` in the rewritten ImageKit URL path or strips it to a relative `/YYYY/MM/file.jpg` path.',
                recommendation: 'Choose "Full Uploads Path (/wp-content/uploads/...) - Recommended" if your ImageKit Origin Base URL is set to your root domain (`https://yourdomain.com`). Choose "Uploads Relative Path" only if your ImageKit Origin Base URL includes `/wp-content/uploads`.',
                examples: [
                    {
                        label: 'Mode 1: Full Uploads Path (When ImageKit Origin = https://yourdomain.com)',
                        code: 'https://ik.imagekit.io/your_id/wp-content/uploads/2026/10/photo.jpg'
                    },
                    {
                        label: 'Mode 2: Uploads Relative Path (When ImageKit Origin = https://yourdomain.com/wp-content/uploads)',
                        code: 'https://ik.imagekit.io/your_id/2026/10/photo.jpg'
                    }
                ],
                tip: 'Check the "Live URL Transformation Preview" box right below this dropdown—it updates in real time as you switch modes!'
            },
            imagekit_auto_quality: {
                title: optionTitles.imagekit_auto_quality,
                category: 'ImageKit Transformations',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Appends ImageKit\'s `q-auto` transformation parameter so ImageKit analyzes each image\'s visual complexity and compresses it to the smallest possible byte size without visible artifacts.',
                recommendation: 'Keep enabled at all times when using ImageKit.',
                examples: [
                    {
                        label: 'Transformation Parameter Added',
                        code: '?tr=q-auto,f-auto'
                    }
                ],
                tip: 'Reduces image weight by an additional 25%–40% even on images that were already compressed before upload.'
            },
            imagekit_auto_format: {
                title: optionTitles.imagekit_auto_format,
                category: 'ImageKit Transformations',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Instructs ImageKit edge servers to inspect the visitor\'s `Accept` HTTP request header and automatically deliver AVIF (to Chrome/Firefox/Edge/iOS 16+), WebP, or optimized JPEG fallback.',
                recommendation: 'Keep enabled at all times when using ImageKit.',
                examples: [
                    {
                        label: 'Automatic Edge Format Negotiation',
                        code: 'Chrome / Firefox / Modern Safari -> Served as image/avif (Smallest)\nOlder WebP Browsers              -> Served as image/webp\nLegacy Clients                   -> Served as optimized JPEG/PNG'
                    }
                ],
                tip: 'Requires zero extra storage on your WordPress hosting server.'
            },
            imagekit_auto_format_mode: {
                title: optionTitles.imagekit_auto_format_mode,
                category: 'ImageKit Transformations',
                impact: 'Safe · Configurable',
                impactType: 'recommended',
                overview: 'Selects the ImageKit transformation syntax used for automatic format conversion (`f-auto` or `fm-auto`).',
                recommendation: 'Both `f-auto` and `fm-auto` negotiate modern formats; keep the default or select `fm-auto` for modern AVIF-first negotiation.',
                examples: [
                    {
                        label: 'URL Query Syntax Comparison',
                        code: 'Standard: ?tr=w-800,q-auto,f-auto\nModern:   ?tr=w-800,q-auto,fm-auto'
                    }
                ],
                tip: 'Watch the Live URL Preview box above to see the exact query string generated.'
            },
            imagekit_max_oversize_ratio: {
                title: optionTitles.imagekit_max_oversize_ratio,
                category: 'ImageKit Transformations',
                impact: 'Bandwidth Saver · Recommended',
                impactType: 'safe',
                overview: 'Caps the maximum image width requested compared to the container\'s rendered CSS display width (accounting for Retina/HiDPI screens without allowing 4000px images inside 300px cards).',
                recommendation: '1.5 is ideal: sharp on Retina/mobile screens while preventing Lighthouse "Properly size images" warnings.',
                examples: [
                    {
                        label: 'How Max Oversize Ratio Calculates Optimal Width',
                        code: 'Rendered Card Width: 400px × 1.5 Ratio = Requests tr=w-600 (Instead of 2400px original!)'
                    }
                ],
                tip: 'Set to `1.2` for aggressive mobile data savings, or `2.0` for ultra-crisp 2x Retina photography sites.'
            },
            imagekit_runtime_correction: {
                title: optionTitles.imagekit_runtime_correction,
                category: 'ImageKit Diagnostics',
                impact: 'Developer Tool · Optional',
                impactType: 'advanced',
                overview: 'When `WP_DEBUG` is enabled, measures actual DOM container widths in the browser and dynamically refines ImageKit `tr=w-*` transformation widths.',
                recommendation: 'Keep enabled for automatic responsive sizing protection during development.',
                examples: [
                    {
                        label: 'Dynamic Width Clamping',
                        code: 'Container measured at 320px -> Rewrites tr=w-1200 to tr=w-480'
                    }
                ],
                tip: 'Works alongside the Frontend Image Inspection HUD Overlay below.'
            },
            imagekit_debug_overlay: {
                title: optionTitles.imagekit_debug_overlay,
                category: 'ImageKit Diagnostics',
                impact: 'Developer Tool · Diagnostics',
                impactType: 'advanced',
                overview: 'Renders a live visual badge overlay on top of every image on the frontend (visible only when `WP_DEBUG` is true) displaying rendered size, intrinsic size, format, and oversize ratio.',
                recommendation: 'Keep OFF on live sites unless actively inspecting image dimensions.',
                examples: [
                    {
                        label: 'HUD Badge Displayed Over Frontend Images',
                        code: '[IK: 400x260px | tr=w-600 | Ratio: 1.5x | AVIF]'
                    }
                ],
                tip: 'Turn this off once you finish auditing your responsive image breakpoints.'
            },

            /* ===================== ADVANCED TAB ===================== */
            exclude_urls: {
                title: optionTitles.exclude_urls,
                category: 'Advanced Cache Rules',
                impact: 'Compatibility · Exclusions',
                impactType: 'safe',
                overview: 'Any page whose URL path matches one of these entries (supports exact paths, prefixes, and `*` wildcards, one per line) will completely bypass both page caching and static drop-in serving.',
                recommendation: 'WooCommerce `/cart/`, `/checkout/`, and `/my-account/` are already excluded automatically. Add custom membership dashboards, dynamic quote calculators, or private client portals here.',
                examples: [
                    {
                        label: 'Exclude Membership, Account & Portal Pages',
                        code: '/members-area/*\n/my-profile/*\n/dashboard/*\n/student-portal/*'
                    },
                    {
                        label: 'Exclude Custom Checkout, Donation & Dynamic Quote Pages',
                        code: '/custom-checkout/\n/donate/*\n/instant-quote/\n/thank-you/*'
                    },
                    {
                        label: 'Exclude Specific Blog Category or Search Landing Paths',
                        code: '/category/live-updates/*\n/events/today/'
                    }
                ],
                tip: 'Click "+ Insert into Field" on any example above to add those URL patterns directly into the box!'
            },
            exclude_cookies: {
                title: optionTitles.exclude_cookies,
                category: 'Advanced Cache Rules',
                impact: 'Compatibility · Exclusions',
                impactType: 'safe',
                overview: 'If a visitor\'s browser sends an HTTP `Cookie` header matching any cookie name or partial prefix listed here (one per line), FastLayer skips serving or storing a cached page for that request.',
                recommendation: 'WordPress login cookies (`wordpress_logged_in_*`) and WooCommerce active session cookies (`woocommerce_items_in_cart`, `wp_woocommerce_session_*`) are already protected automatically. Add custom membership, currency-switcher, or geo-location cookies here.',
                examples: [
                    {
                        label: 'Multi-Currency & Multilingual Switcher Cookies (WPML, Polylang, CURCY)',
                        code: 'wcml_client_currency\npll_language\nwmc_current_currency\naelia_cs_selected_currency'
                    },
                    {
                        label: 'Membership & LMS Plugin Session Cookies (MemberPress, LearnDash, Restrict Content)',
                        code: 'mplk\nmepr_Shown_Popup\nwp-postpass_\nedd_items_in_cart'
                    }
                ],
                tip: 'Do NOT add analytics cookies like `_ga` or `_fbp` here—those cookies exist on every visitor and would disable caching site-wide!'
            },
            exclude_user_agents: {
                title: optionTitles.exclude_user_agents,
                category: 'Advanced Cache Rules',
                impact: 'Compatibility · Exclusions',
                impactType: 'safe',
                overview: 'Requests whose `User-Agent` HTTP header contains any string listed here (case-insensitive substring match, one per line) will bypass page caching and receive a fresh dynamic response.',
                recommendation: 'Leave empty for most sites unless you need to bypass cache for a specific custom mobile app webview, uptime monitor, or internal crawler.',
                examples: [
                    {
                        label: 'Exclude Custom Mobile App WebViews or Specific Bots',
                        code: 'MyCustomAppWebView\nStatusCake\nUptimeRobot'
                    }
                ],
                tip: 'Do not exclude `Googlebot` or `Mozilla`—search engines should always receive your fastest cached pages!'
            },
            debug_mode: {
                title: optionTitles.debug_mode,
                category: 'Advanced Diagnostics',
                impact: 'Developer Tool · Diagnostics',
                impactType: 'advanced',
                overview: 'Enables cache decision tracing (recording the last hit/miss/skip reason for the Cache tab debug table) and writes diagnostic events to `wp-content/debug.log` when `WP_DEBUG_LOG` is active.',
                recommendation: 'Keep disabled in normal production operation because tracing writes a transient update on front-end requests. Enable only when diagnosing why a page is not caching.',
                examples: [
                    {
                        label: 'What Debug Mode Records in the Cache Tab Diagnostic Panel',
                        code: 'Last cache hook:  template_redirect\nLast URL:         https://yourdomain.com/shop/\nLast skip reason: none\nLast save result: saved (42.8 KB)'
                    }
                ],
                tip: 'Remember to turn Debug Mode back OFF once you finish troubleshooting so front-end requests don\'t write debug transients.'
            },

            /* ===================== SCRIPT MANAGER & HEARTBEAT TAB ===================== */
            heartbeat_control: {
                title: optionTitles.heartbeat_control,
                category: 'Heartbeat API Control',
                impact: 'Server CPU Saver · Recommended',
                impactType: 'recommended',
                overview: 'Controls the WordPress Heartbeat API (`admin-ajax.php` background polling), which by default sends a POST request every 15 seconds from every open browser tab—often causing high CPU usage and `508 Resource Limit` errors on shared hosts.',
                recommendation: 'Choose "Reduce Frequency (Recommended - 60s)" so post auto-saves and edit locks continue working in `/wp-admin/` while cutting server AJAX requests by 75%.',
                examples: [
                    {
                        label: 'CPU Request Reduction Comparison',
                        code: 'Default WordPress (15s) -> 240 admin-ajax.php POST requests per hour per tab\nFastLayer Reduced (60s) ->  60 admin-ajax.php POST requests per hour (75% less CPU!)'
                    }
                ],
                tip: 'Avoid selecting "Disable Completely" if multiple authors edit posts simultaneously or if you use Elementor\'s live editor.'
            },
            heartbeat_frontend_behavior: {
                title: optionTitles.heartbeat_frontend_behavior,
                category: 'Heartbeat API Control',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Controls whether the WordPress Heartbeat API script (`heartbeat.min.js`) is allowed to run on public front-end pages.',
                recommendation: 'Keep set to "Disable on Frontend (Recommended)". Public visitors reading your pages have zero need to poll `/wp-admin/admin-ajax.php`.',
                examples: [
                    {
                        label: 'Script Unloaded on Public Pages',
                        code: '/wp-includes/js/heartbeat.min.js (Eliminates background admin-ajax polling)'
                    }
                ],
                tip: 'If a front-end auction or live-bidding plugin specifically requires Heartbeat on public pages, switch this to "Follow Global Frequency".'
            },
            heartbeat_frequency: {
                title: optionTitles.heartbeat_frequency,
                category: 'Heartbeat API Control',
                impact: 'Safe · Configurable',
                impactType: 'safe',
                overview: 'Sets the exact polling interval in seconds (between 15 and 120 seconds) when Heartbeat Behavior is set to "Reduce Frequency".',
                recommendation: '60 seconds is recommended by almost all managed WordPress hosts (WP Engine, Kinsta, Cloudways, SiteGround).',
                examples: [
                    {
                        label: 'Recommended Interval Values',
                        code: '60   /* Recommended: Ideal balance for post autosave & low CPU usage */\n90   /* High-traffic shared hosting servers */\n120  /* Maximum throttling (1 tick every 2 minutes) */'
                    }
                ],
                tip: 'This setting takes effect whenever Heartbeat Behavior is set to "Reduce Frequency".'
            },
            enable_script_manager: {
                title: optionTitles.enable_script_manager,
                category: 'Asset CleanUp & Dequeue',
                impact: 'Advanced · Bloat Removal',
                impactType: 'advanced',
                overview: 'Activates FastLayer\'s lightweight Asset CleanUp engine, allowing you to completely dequeue unused WordPress script and stylesheet handles across the public frontend.',
                recommendation: 'Enable if you want to strip unneeded plugin scripts/styles (like `wp-embed` or unused block/plugin assets) listed in the two boxes below.',
                examples: [
                    {
                        label: 'How to Find Any Plugin\'s Handle Name in Browser View-Source',
                        code: '<!-- Look at the id="..." attribute on <link> or <script> tags: -->\n<link rel="stylesheet" id="contact-form-7-css" ...>  --> Handle is: contact-form-7\n<script id="wp-embed-js" ...></script>               --> Handle is: wp-embed'
                    }
                ],
                tip: 'Strip the trailing `-js` or `-css` from the HTML `id` attribute when entering a handle name below.'
            },
            disabled_scripts_list: {
                title: optionTitles.disabled_scripts_list,
                category: 'Asset CleanUp & Dequeue',
                impact: 'Advanced · Custom Input',
                impactType: 'advanced',
                overview: 'Calls `wp_dequeue_script()` and `wp_deregister_script()` on the public frontend for every WordPress script handle entered here (one handle per line).',
                recommendation: 'Only add handles for scripts you are certain are not needed across your public pages (e.g., `wp-embed` or `comment-reply` if comments are disabled).',
                examples: [
                    {
                        label: 'Safe WordPress Core Bloat Handles (Embeds & Comments)',
                        code: 'wp-embed\ncomment-reply'
                    },
                    {
                        label: 'Common Plugin Script Handles (Use Only If Not Needed Site-Wide)',
                        code: 'contact-form-7\nwoocommerce-general'
                    }
                ],
                tip: 'Inspect your page source (`Ctrl+U`), find `<script id="example-handle-js">`, remove the `-js` suffix, and enter `example-handle`.'
            },
            disabled_styles_list: {
                title: optionTitles.disabled_styles_list,
                category: 'Asset CleanUp & Dequeue',
                impact: 'Advanced · Custom Input',
                impactType: 'advanced',
                overview: 'Calls `wp_dequeue_style()` and `wp_deregister_style()` on the public frontend for every WordPress stylesheet handle entered here (one handle per line).',
                recommendation: 'Great for unloading `classic-theme-styles` or unused plugin stylesheets that load on every page.',
                examples: [
                    {
                        label: 'Common Unused Core Stylesheet Handles',
                        code: 'classic-theme-styles\nwp-block-library-theme'
                    },
                    {
                        label: 'Example Third-Party Plugin Style Handles',
                        code: 'contact-form-7\nyaap-font-awesome'
                    }
                ],
                tip: 'Inspect your page source (`Ctrl+U`), find `<link rel="stylesheet" id="example-style-css">`, remove the `-css` suffix, and enter `example-style`.'
            },

            /* ===================== WOOCOMMERCE TAB ===================== */
            enable_woocommerce_turbo: {
                title: optionTitles.enable_woocommerce_turbo,
                category: 'WooCommerce Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Master switch that activates FastLayer\'s eCommerce optimization suite—stripping WooCommerce bloat from non-shop pages while keeping Cart, Checkout, and My Account 100% dynamic and accurate.',
                recommendation: 'Keep enabled on every site running WooCommerce.',
                examples: [
                    {
                        label: 'What WooCommerce Turbo Protects Automatically',
                        code: '• Never caches /cart/, /checkout/, or /my-account/\n• Bypasses cache when woocommerce_items_in_cart cookie is active\n• Preserves woocommerce_recently_viewed product tracking'
                    }
                ],
                tip: 'Even if WooCommerce is not installed yet, keeping this enabled ensures your store is optimized the moment you activate WooCommerce.'
            },
            wc_disable_cart_fragments: {
                title: optionTitles.wc_disable_cart_fragments,
                category: 'WooCommerce Optimization',
                impact: 'Huge Speedup · Recommended',
                impactType: 'recommended',
                overview: 'Dequeues `wc-cart-fragments` on regular blog posts, homepage, and landing pages where no WooCommerce cart widget is needed, while keeping it active on Shop, Product, Cart, and Checkout pages.',
                recommendation: 'Strongly recommended! By default, WooCommerce fires an uncacheable `/?wc-ajax=get_refreshed_fragments` request on every page view, adding 400ms–1,200ms of server wait time.',
                examples: [
                    {
                        label: 'Uncacheable Request Eliminated on Non-Shop Pages',
                        code: 'POST /?wc-ajax=get_refreshed_fragments (Saved ~650ms TTFB & MySQL load)'
                    }
                ],
                tip: 'Cart fragments automatically remain active on all WooCommerce shop, category, product, cart, and checkout pages.'
            },
            wc_dequeue_styles_non_shop: {
                title: optionTitles.wc_dequeue_styles_non_shop,
                category: 'WooCommerce Optimization',
                impact: 'High Impact · Recommended',
                impactType: 'recommended',
                overview: 'Unloads `woocommerce-general.css`, `woocommerce-layout.css`, `woocommerce-smallscreen.css`, and `wc-blocks-style.css` on standard pages and blog posts that do not display products.',
                recommendation: 'Enable so your blog articles, About page, and Contact page don\'t download 120KB+ of unused eCommerce CSS.',
                examples: [
                    {
                        label: 'Stylesheets Unloaded on Non-Store Pages',
                        code: 'woocommerce-general\nwoocommerce-layout\nwoocommerce-smallscreen\nwc-blocks-style'
                    }
                ],
                tip: 'If you embed a `[products]` shortcode on a custom landing page and notice unstyled product cards, disable this toggle.'
            },
            wc_defer_scripts: {
                title: optionTitles.wc_defer_scripts,
                category: 'WooCommerce Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Adds the `defer` attribute to front-end WooCommerce scripts (`wc-add-to-cart`, `zoom`, `flexslider`, `photoswipe`, `woocommerce`) so product images and prices paint immediately without script blocking.',
                recommendation: 'Keep enabled for faster Largest Contentful Paint (LCP) on single product pages and category archives.',
                examples: [
                    {
                        label: 'Deferred WooCommerce Script Handles',
                        code: 'wc-add-to-cart\nwc-single-product\nzoom / flexslider / photoswipe-ui-default\nwoocommerce'
                    }
                ],
                tip: 'Checkout payment scripts on `/checkout/` are automatically kept in safe execution order.'
            },

            /* ===================== DATABASE TAB ===================== */
            db_clean_post_revisions: {
                title: optionTitles.db_clean_post_revisions,
                category: 'Database Optimization',
                impact: 'Safe · Space Saver',
                impactType: 'safe',
                overview: 'Deletes historical `revision` rows from `wp_posts` created every time you edited and updated a post or page. Your currently published posts and pages are never touched.',
                recommendation: 'Safe to clean periodically—especially on sites where 50+ revisions accumulate per article.',
                examples: [
                    {
                        label: 'Database Query Target',
                        code: 'DELETE FROM wp_posts WHERE post_type = "revision" (Published posts remain 100% untouched)'
                    }
                ],
                tip: 'Finish any active editing sessions before cleaning revisions if you might want to revert a draft you edited today.'
            },
            db_clean_trashed_posts: {
                title: optionTitles.db_clean_trashed_posts,
                category: 'Database Optimization',
                impact: 'Safe · Cleanup',
                impactType: 'safe',
                overview: 'Permanently empties posts, pages, and custom post types currently sitting in the WordPress Trash (`post_status = "trash"`).',
                recommendation: 'Enable whenever you want to free up database rows from deleted content.',
                examples: [
                    {
                        label: 'Records Removed',
                        code: 'Posts & Pages with post_status = "trash" (Equivalent to clicking "Empty Trash")'
                    }
                ],
                tip: 'Double-check your Posts -> Trash folder first if you recently trashed something by mistake.'
            },
            db_clean_spam_comments: {
                title: optionTitles.db_clean_spam_comments,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Permanently removes comments marked as Spam (`comment_approved = "spam"`) and trashed comments from `wp_comments` and their associated metadata.',
                recommendation: 'Always safe and recommended—spam comments bloat `wp_comments` and slow down comment queries.',
                examples: [
                    {
                        label: 'Records Removed',
                        code: 'wp_comments WHERE comment_approved IN ("spam", "trash")'
                    }
                ],
                tip: 'Approved and pending moderation comments are never affected.'
            },
            db_clean_auto_drafts: {
                title: optionTitles.db_clean_auto_drafts,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Removes temporary `auto-draft` rows automatically created by WordPress whenever you click "Add New Post" and close the tab without saving.',
                recommendation: 'Safe to clean anytime. Saved Drafts (`post_status = "draft"`) are completely preserved.',
                examples: [
                    {
                        label: 'Auto-Draft vs. Saved Draft',
                        code: 'post_status = "auto-draft" -> Removed (Abandoned blank editor sessions)\npost_status = "draft"      -> Kept Safe (Your actual unpublished drafts)'
                    }
                ],
                tip: 'Make sure no author is currently typing in an unsaved "Add New" screen while running this cleanup.'
            },
            db_clean_all_transients: {
                title: optionTitles.db_clean_all_transients,
                category: 'Database Optimization',
                impact: 'Safe · Cache Reset',
                impactType: 'safe',
                overview: 'Removes temporary cached option rows (`_transient_*` and `_site_transient_*`) stored in `wp_options`. WordPress and plugins regenerate needed transients automatically.',
                recommendation: 'Use this when `wp_options` has grown large or after uninstalling plugins that left behind stale transient caches.',
                examples: [
                    {
                        label: 'Option Rows Cleaned',
                        code: '_transient_*\n_transient_timeout_*\n_site_transient_*'
                    }
                ],
                tip: 'Active FastLayer background batch locks are automatically protected during transient cleanup.'
            },
            db_clean_expired_transients: {
                title: optionTitles.db_clean_expired_transients,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Deletes only transient rows in `wp_options` whose expiration timestamp has already passed (`_transient_timeout_* < NOW()`), plus orphaned timeout rows.',
                recommendation: '100% safe to run at any time—removes dead cache rows without invalidating active plugin transients.',
                examples: [
                    {
                        label: 'Targeted Cleanup Logic',
                        code: 'Removes _transient_* where timeout < UNIX_TIMESTAMP() + orphan timeout rows'
                    }
                ],
                tip: 'Reduces `wp_options` table bloat and speeds up autoloaded option queries.'
            },
            db_clean_oembed_cache: {
                title: optionTitles.db_clean_oembed_cache,
                category: 'Database Optimization',
                impact: 'Safe · Space Saver',
                impactType: 'safe',
                overview: 'Clears cached `_oembed_*` and `_oembed_time_*` rows stored in `wp_postmeta` for embedded YouTube, Twitter/X, Vimeo, and Spotify links.',
                recommendation: 'Enable if you want WordPress to refresh stale embed previews or shrink a bloated `wp_postmeta` table.',
                examples: [
                    {
                        label: 'Postmeta Keys Cleaned',
                        code: '_oembed_*\n_oembed_time_*'
                    }
                ],
                tip: 'WordPress automatically re-fetches active oEmbed HTML the next time a post with an embed is viewed.'
            },
            db_clean_duplicated_postmeta: {
                title: optionTitles.db_clean_duplicated_postmeta,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Finds identical `(post_id, meta_key, meta_value)` rows in `wp_postmeta` and removes the redundant duplicates while keeping one original row intact.',
                recommendation: 'Safe and highly effective on WooCommerce and page-builder sites where import tools often duplicate postmeta rows.',
                examples: [
                    {
                        label: 'Deduplication Guarantee',
                        code: 'Keeps MIN(meta_id) for each identical (post_id, meta_key, meta_value) group; deletes exact clones.'
                    }
                ],
                tip: 'Shrinking `wp_postmeta` directly speeds up WooCommerce product filtering and admin post searches.'
            },
            db_clean_duplicated_commentmeta: {
                title: optionTitles.db_clean_duplicated_commentmeta,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'safe',
                overview: 'Removes exact duplicate `(comment_id, meta_key, meta_value)` records in `wp_commentmeta` while preserving the primary record.',
                recommendation: 'Safe to enable alongside other metadata cleanups.',
                examples: [
                    {
                        label: 'Deduplication Guarantee',
                        code: 'Keeps 1 unique row per (comment_id, meta_key, meta_value) in wp_commentmeta'
                    }
                ],
                tip: 'Helps keep WooCommerce order notes and review metadata lean.'
            },
            db_clean_duplicated_usermeta: {
                title: optionTitles.db_clean_duplicated_usermeta,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'safe',
                overview: 'Removes exact duplicate `(user_id, meta_key, meta_value)` rows in `wp_usermeta` while keeping the original entry.',
                recommendation: 'Safe to run—especially helpful on membership or WooCommerce stores with thousands of customer accounts.',
                examples: [
                    {
                        label: 'Deduplication Guarantee',
                        code: 'Keeps 1 unique row per (user_id, meta_key, meta_value) in wp_usermeta'
                    }
                ],
                tip: 'Improves login and customer profile query performance.'
            },
            db_clean_duplicated_termmeta: {
                title: optionTitles.db_clean_duplicated_termmeta,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'safe',
                overview: 'Removes exact duplicate `(term_id, meta_key, meta_value)` rows in `wp_termmeta` (categories, tags, and WooCommerce product attributes).',
                recommendation: 'Safe to enable at any time.',
                examples: [
                    {
                        label: 'Deduplication Guarantee',
                        code: 'Keeps 1 unique row per (term_id, meta_key, meta_value) in wp_termmeta'
                    }
                ],
                tip: 'Keeps category and product attribute queries fast.'
            },
            db_clean_orphaned_postmeta: {
                title: optionTitles.db_clean_orphaned_postmeta,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Removes rows in `wp_postmeta` whose `post_id` no longer exists in `wp_posts` (left behind when posts, products, or attachments were deleted improperly).',
                recommendation: 'Always safe and recommended—orphaned postmeta rows are unreachable dead weight in your database.',
                examples: [
                    {
                        label: 'Orphan Detection Logic',
                        code: 'DELETE pm FROM wp_postmeta pm LEFT JOIN wp_posts p ON p.ID = pm.post_id WHERE p.ID IS NULL'
                    }
                ],
                tip: 'Often reclaims megabytes of wasted space on older WordPress installations.'
            },
            db_clean_orphaned_usermeta: {
                title: optionTitles.db_clean_orphaned_usermeta,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Removes rows in `wp_usermeta` whose `user_id` no longer exists in `wp_users`.',
                recommendation: 'Safe to enable whenever cleaning your database.',
                examples: [
                    {
                        label: 'Orphan Detection Logic',
                        code: 'Removes wp_usermeta rows where user_id does not exist in wp_users'
                    }
                ],
                tip: 'Cleans up leftover metadata from deleted spam user registrations.'
            },
            db_clean_orphaned_termmeta: {
                title: optionTitles.db_clean_orphaned_termmeta,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Removes rows in `wp_termmeta` whose `term_id` no longer exists in `wp_terms`.',
                recommendation: 'Safe to enable at any time.',
                examples: [
                    {
                        label: 'Orphan Detection Logic',
                        code: 'Removes wp_termmeta rows where term_id does not exist in wp_terms'
                    }
                ],
                tip: 'Cleans up metadata from deleted product categories and tags.'
            },
            db_clean_orphaned_commentmeta: {
                title: optionTitles.db_clean_orphaned_commentmeta,
                category: 'Database Optimization',
                impact: 'Safe · Recommended',
                impactType: 'recommended',
                overview: 'Removes rows in `wp_commentmeta` whose `comment_id` no longer exists in `wp_comments` (often left behind by deleted spam comments).',
                recommendation: 'Safe and recommended—especially after cleaning thousands of spam comments.',
                examples: [
                    {
                        label: 'Orphan Detection Logic',
                        code: 'Removes wp_commentmeta rows where comment_id does not exist in wp_comments'
                    }
                ],
                tip: 'Run together with "Clean Spam Comments" for a completely clean comment table.'
            }
        };

        var $guideModal = $('#wpfl-option-guide-modal');
        var $lastGuideTrigger = null;
        var activeGuideFieldEl = null;

        function extractOptionKeyFromField($container) {
            var $named = $container.find('input[name^="fastlayer_options["], select[name^="fastlayer_options["], textarea[name^="fastlayer_options["]').last();
            if ($named.length) {
                var nameAttr = $named.attr('name') || '';
                var match = nameAttr.match(/fastlayer_options\[([^\]]+)\]/);
                if (match && match[1]) {
                    return {
                        key: match[1],
                        inputEl: $named
                    };
                }
            }
            var cleanupKey = $container.attr('data-cleanup-key');
            if (cleanupKey) {
                return {
                    key: cleanupKey,
                    inputEl: $container.find('input[type="checkbox"]').first()
                };
            }
            return null;
        }

        function buildFallbackGuide(key, $container) {
            var labelText = $container.find('.wpfl-toggle-label, label[for], h3').first().text().trim() || key;
            var descText = $container.find('.description, .wpfl-db-description').first().text().trim() || 'Configure this optimization setting according to your site setup.';
            return {
                title: labelText,
                category: 'FastLayer Setting',
                impact: 'Recommended',
                impactType: 'safe',
                overview: descText,
                recommendation: 'Test your frontend in an Incognito window after changing this setting and purge cache if needed.',
                examples: [
                    {
                        label: 'Option Key in fastlayer_options',
                        code: key
                    }
                ],
                tip: 'You can always restore safe defaults from the Dashboard "Restore Safe Settings" action if a conflict occurs.'
            };
        }

        // Only show "Details & Examples" button on fields that genuinely need exclusion patterns, URLs, handles, or advanced compatibility guidance
        var GUIDE_ENABLED_KEYS = {
            // CSS Tab
            enable_css_delivery: true,
            enable_rucss: true,
            rucss_exclusions: true,
            critical_css_custom: true,
            exclude_css_files: true,
            // Fonts Tab
            preload_fonts_list: true,
            // JS Tab
            exclude_js_files: true,
            enable_js_defer: true,
            exclude_js_defer: true,
            enable_js_smart_delay: true,
            smart_js_delay_exclusions: true,
            // CDN Tab
            cdn_cname: true,
            imagekit_endpoint: true,
            imagekit_origin_path_mode: true,
            // Advanced Rules Tab
            exclude_urls: true,
            exclude_cookies: true,
            exclude_user_agents: true,
            // Script Manager Tab
            disabled_scripts_list: true,
            disabled_styles_list: true
        };

        $('.wpfl-field').each(function () {
            var $container = $(this);
            if ($container.find('.wpfl-option-guide-btn').length) {
                return;
            }
            var extracted = extractOptionKeyFromField($container);
            if (!extracted || !extracted.key || !GUIDE_ENABLED_KEYS[extracted.key]) {
                return;
            }

            var guideData = OPTION_GUIDES[extracted.key] || buildFallbackGuide(extracted.key, $container);
            var isTextField = extracted.inputEl && (extracted.inputEl.is('textarea') || (extracted.inputEl.is('input') && extracted.inputEl.attr('type') === 'text'));
            var btnLabel = isTextField ? 'Details & Exclusion Examples' : 'Details & Examples';
            if (extracted.key === 'preload_fonts_list' || extracted.key === 'critical_css_custom' || extracted.key === 'cdn_cname' || extracted.key === 'imagekit_endpoint') {
                btnLabel = 'Details & Ready Examples';
            }

            var $guideRow = $(
                '<div class="wpfl-field-guide-row">' +
                    '<button type="button" class="wpfl-option-guide-btn" data-wpfl-guide-key="' + extracted.key + '">' +
                        '<span class="dashicons dashicons-book-alt" aria-hidden="true"></span>' +
                        '<span class="wpfl-option-guide-btn-text">' + btnLabel + '</span>' +
                        '<span class="wpfl-option-guide-btn-pill">' + (guideData.examples ? guideData.examples.length : 1) + (guideData.examples && guideData.examples.length === 1 ? ' Example' : ' Examples') + '</span>' +
                    '</button>' +
                '</div>'
            );

            var $desc = $container.find('p.description').last();
            if ($desc.length) {
                $desc.after($guideRow);
            } else {
                $container.append($guideRow);
            }
        });

        function openOptionGuideModal(key, $triggerBtn) {
            if (!$guideModal.length) {
                return;
            }
            var $container = $triggerBtn.closest('.wpfl-field, .wpfl-db-card');
            var extracted = extractOptionKeyFromField($container);
            var guide = OPTION_GUIDES[key] || buildFallbackGuide(key, $container);

            $lastGuideTrigger = $triggerBtn;
            activeGuideFieldEl = extracted ? extracted.inputEl : null;

            var canInsert = activeGuideFieldEl && (activeGuideFieldEl.is('textarea') || (activeGuideFieldEl.is('input') && activeGuideFieldEl.attr('type') === 'text'));

            $('#wpfl-guide-modal-category').text(guide.category || 'Optimization');
            var $impactBadge = $('#wpfl-guide-modal-impact');
            $impactBadge
                .text(guide.impact || 'Recommended')
                .attr('data-impact-type', guide.impactType || 'safe');

            $('#wpfl-guide-modal-title').text(guide.title || key);
            $('#wpfl-guide-modal-overview').text(guide.overview || '');
            $('#wpfl-guide-modal-recommendation').text(guide.recommendation || '');
            $('#wpfl-guide-modal-tip').text(guide.tip || '');

            if (canInsert) {
                $('#wpfl-guide-examples-heading').text('Ready-to-Use Examples (1-Click Copy or Insert)');
                $('#wpfl-guide-examples-hint').text('Click "+ Insert into Field" to add directly to this setting').show();
            } else {
                $('#wpfl-guide-examples-heading').text('Examples & Technical Reference');
                $('#wpfl-guide-examples-hint').hide();
            }

            var $examplesList = $('#wpfl-guide-modal-examples').empty();
            var examples = Array.isArray(guide.examples) ? guide.examples : [];

            examples.forEach(function (ex) {
                var $card = $('<div class="wpfl-guide-example-card"></div>');
                var $top = $('<div class="wpfl-guide-example-top"></div>');
                $top.append($('<span class="wpfl-guide-example-label"></span>').text(ex.label || 'Example'));

                var $actions = $('<div class="wpfl-guide-example-actions"></div>');

                var $copyBtn = $(
                    '<button type="button" class="wpfl-guide-action-btn wpfl-guide-copy-btn">' +
                        '<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>' +
                        '<span class="wpfl-guide-btn-label">Copy</span>' +
                    '</button>'
                );
                $copyBtn.attr('data-code', ex.code || '');
                $actions.append($copyBtn);

                if (canInsert) {
                    var $insertBtn = $(
                        '<button type="button" class="wpfl-guide-action-btn wpfl-guide-insert-btn">' +
                            '<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>' +
                            '<span class="wpfl-guide-btn-label">Insert into Field</span>' +
                        '</button>'
                    );
                    $insertBtn.attr('data-code', ex.code || '');
                    $actions.append($insertBtn);
                }

                $top.append($actions);
                $card.append($top);

                var $pre = $('<pre class="wpfl-guide-example-code"><code></code></pre>');
                $pre.find('code').text(ex.code || '');
                $card.append($pre);

                $examplesList.append($card);
            });

            $guideModal.prop('hidden', false).addClass('is-open');
            $('body').addClass('wpfl-modal-open');
            setTimeout(function () {
                $('#wpfl-guide-modal-close-x').trigger('focus');
            }, 30);
        }

        function closeOptionGuideModal() {
            if (!$guideModal.length || $guideModal.prop('hidden')) {
                return;
            }
            $guideModal.removeClass('is-open').prop('hidden', true);
            $('body').removeClass('wpfl-modal-open');
            if ($lastGuideTrigger && $lastGuideTrigger.length) {
                $lastGuideTrigger.trigger('focus');
            }
        }

        $(document).on('click', '.wpfl-option-guide-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $btn = $(this);
            var key = $btn.attr('data-wpfl-guide-key');
            if (key) {
                openOptionGuideModal(key, $btn);
            }
        });

        $(document).on('click', '[data-wpfl-guide-close]', function (e) {
            e.preventDefault();
            closeOptionGuideModal();
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && $guideModal.length && !$guideModal.prop('hidden')) {
                closeOptionGuideModal();
            }
        });

        // 1-Click Copy inside Option Guide Modal
        $(document).on('click', '.wpfl-guide-copy-btn', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var code = $btn.attr('data-code') || '';
            var $label = $btn.find('.wpfl-guide-btn-label');

            var onCopied = function () {
                $btn.addClass('is-copied');
                $label.text('Copied!');
                setTimeout(function () {
                    $btn.removeClass('is-copied');
                    $label.text('Copy');
                }, 1800);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(onCopied).catch(function () {
                    fallbackCopyText(code, onCopied);
                });
            } else {
                fallbackCopyText(code, onCopied);
            }
        });

        function fallbackCopyText(text, callback) {
            var $temp = $('<textarea style="position:fixed;left:-9999px;top:0;"></textarea>').val(text);
            $('body').append($temp);
            $temp[0].select();
            try {
                document.execCommand('copy');
                if (callback) {
                    callback();
                }
            } catch (err) {
                // ignore
            }
            $temp.remove();
        }

        // 1-Click "+ Insert into Field" inside Option Guide Modal
        $(document).on('click', '.wpfl-guide-insert-btn', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var code = ($btn.attr('data-code') || '').trim();
            if (!code || !activeGuideFieldEl || !activeGuideFieldEl.length) {
                return;
            }

            if (activeGuideFieldEl.is('textarea')) {
                var currentVal = activeGuideFieldEl.val().trim();
                var existingLines = currentVal ? currentVal.split('\n').map(function (l) { return l.trim(); }).filter(Boolean) : [];
                var newLines = code.split('\n').map(function (l) { return l.trim(); }).filter(Boolean);
                newLines.forEach(function (line) {
                    if (existingLines.indexOf(line) === -1) {
                        existingLines.push(line);
                    }
                });
                activeGuideFieldEl.val(existingLines.join('\n')).trigger('change');
            } else {
                var firstLine = code.split('\n')[0].trim();
                activeGuideFieldEl.val(firstLine).trigger('change').trigger('input');
            }

            activeGuideFieldEl.addClass('wpfl-field-highlight-pulse');
            setTimeout(function () {
                if (activeGuideFieldEl) {
                    activeGuideFieldEl.removeClass('wpfl-field-highlight-pulse');
                }
            }, 2200);

            var $label = $btn.find('.wpfl-guide-btn-label');
            $btn.addClass('is-inserted');
            $label.text('Added to Field!');
            setTimeout(function () {
                $btn.removeClass('is-inserted');
                $label.text('Insert into Field');
            }, 1800);
        });

        // -----------------------------------------------------------------
        // Ctrl+K Quick Search & Command Palette + Deep-Link Field Focus
        // -----------------------------------------------------------------
        var $cmdModal = $('#wpfl-command-palette-modal');
        var $cmdInput = $('#wpfl-cmd-input');
        var $cmdResults = $('#wpfl-cmd-results');
        var cmdSelectedIndex = 0;
        var cmdFilteredItems = [];

        var CATEGORY_TAB_MAP = {
            'Page Cache': 'boost',
            'Cache Preload': 'boost',
            'Navigation Speed': 'boost',
            'HTML Optimization': 'boost',
            'CSS Optimization': 'boost',
            'Fonts Optimization': 'boost',
            'JavaScript Optimization': 'boost',
            'Media Optimization': 'boost',
            'CDN Integration': 'boost',
            'ImageKit CDN': 'boost',
            'Database Cleanup': 'tools',
            'Heartbeat Control': 'tools',
            'Script Manager': 'tools',
            'WooCommerce Turbo': 'boost',
            'Cache Exclusions': 'rules',
            'Diagnostics': 'tools'
        };

        function buildCommandCatalog() {
            var items = [
                {
                    key: '__nav_dashboard',
                    title: 'Open FastLayer overview',
                    category: 'Quick Action',
                    badge: 'Navigation',
                    tab: 'overview',
                    icon: 'dashicons-dashboard',
                    keywords: 'dashboard home overview presets pagespeed stats cache clear'
                },
                {
                    key: 'db_cleanup_schedule',
                    title: 'Automatic Scheduled Database Cleanup (Daily / Weekly / Monthly)',
                    category: 'Database Cleanup',
                    badge: 'Pro Automation',
                    tab: 'tools',
                    icon: 'dashicons-calendar-alt',
                    keywords: 'schedule cron automatic database cleanup weekly daily monthly'
                },
                {
                    key: '__nav_import_export',
                    title: 'Export or Import Configuration Snapshot (JSON)',
                    category: 'Quick Action',
                    badge: 'Backup & Restore',
                    tab: 'tools',
                    icon: 'dashicons-database-export',
                    keywords: 'backup export import json migrate settings restore'
                }
            ];

            Object.keys(OPTION_GUIDES).forEach(function (k) {
                var g = OPTION_GUIDES[k];
                var overviewKeys = settings.overview_option_keys || [];
                var ruleKeys = ['exclude_css_files', 'exclude_js_files', 'exclude_js_defer', 'lazyload_exclusions'];
                var tabKey = CATEGORY_TAB_MAP[g.category] || 'overview';
                if (overviewKeys.indexOf(k) !== -1) {
                    tabKey = 'overview';
                } else if (ruleKeys.indexOf(k) !== -1) {
                    tabKey = 'rules';
                }
                items.push({
                    key: k,
                    title: g.title || k,
                    category: g.category || 'Setting',
                    badge: g.impact || 'Setting',
                    tab: tabKey,
                    icon: 'dashicons-admin-settings',
                    keywords: [k, g.title, g.category, g.overview].join(' ').toLowerCase()
                });
            });

            return items;
        }

        var COMMAND_CATALOG = buildCommandCatalog();

        function focusSettingOnCurrentPage(key) {
            if (!key || key.indexOf('__') === 0) {
                return false;
            }
            if (key === 'enable_rucss') key = 'enable_css_remove_unused';
            var $el = $('#' + key);
            if (!$el.length) {
                $el = $('[name="fastlayer_options[' + key + ']"]').last();
            }
            if (!$el.length) {
                $el = $('[data-cleanup-key="' + key + '"]').first();
            }
            if (!$el.length) {
                return false;
            }

            var $hiddenRow = $el.closest('[data-wpfl-option-parent][hidden]');
            if ($hiddenRow.length) {
                var parent = $hiddenRow.attr('data-wpfl-option-parent');
                $el = $('[data-high-risk-field="' + parent + '"]').first();
                if (!$el.length) {
                    var parentItem = COMMAND_CATALOG.find(function (item) { return item.key === parent; });
                    if (parentItem && parentItem.tab !== $('[data-wpfl-settings-tab]').attr('data-wpfl-settings-tab')) {
                        executeCommandItem(parentItem);
                        return true;
                    }
                    return false;
                }
            }
            showBoostPanelFor($el);
            $el.parents('details').prop('open', true);
            var $container = $el.closest('.wpfl-field, .wpfl-db-card, .wpfl-db-schedule-card');
            if (!$container.length) {
                $container = $el;
            }

            $('html, body').animate(
                { scrollTop: Math.max(0, $container.offset().top - 110) },
                260
            );
            $container.addClass('wpfl-field-highlight-pulse');
            setTimeout(function () {
                $container.removeClass('wpfl-field-highlight-pulse');
            }, 2600);
            return true;
        }

        function renderCommandResults(query) {
            if (!$cmdResults.length) {
                return;
            }
            var q = (query || '').trim().toLowerCase();
            if (!q) {
                cmdFilteredItems = COMMAND_CATALOG.slice(0, 14);
            } else {
                var terms = q.split(/\s+/);
                cmdFilteredItems = COMMAND_CATALOG.filter(function (item) {
                    var hay = (item.title + ' ' + item.category + ' ' + item.keywords).toLowerCase();
                    return terms.every(function (t) {
                        return hay.indexOf(t) !== -1;
                    });
                }).slice(0, 18);
            }

            cmdSelectedIndex = 0;
            $cmdResults.empty();

            if (!cmdFilteredItems.length) {
                $cmdResults.append(
                    '<div class="wpfl-cmd-empty">' +
                        '<span class="dashicons dashicons-search" aria-hidden="true"></span>' +
                        '<p>No matching settings or commands found. Try keywords like <strong>delay js</strong>, <strong>exclude</strong>, <strong>webp</strong>, or <strong>database</strong>.</p>' +
                    '</div>'
                );
                return;
            }

            cmdFilteredItems.forEach(function (item, idx) {
                var $row = $(
                    '<button type="button" class="wpfl-cmd-item" role="option">' +
                        '<span class="wpfl-cmd-item-icon"><span class="dashicons ' + item.icon + '" aria-hidden="true"></span></span>' +
                        '<span class="wpfl-cmd-item-main">' +
                            '<strong class="wpfl-cmd-item-title"></strong>' +
                            '<span class="wpfl-cmd-item-cat"></span>' +
                        '</span>' +
                        '<span class="wpfl-cmd-item-badge"></span>' +
                    '</button>'
                );
                if (idx === cmdSelectedIndex) {
                    $row.addClass('is-active');
                }
                $row.attr('data-cmd-index', idx);
                $row.find('.wpfl-cmd-item-title').text(item.title);
                $row.find('.wpfl-cmd-item-cat').text(item.category);
                $row.find('.wpfl-cmd-item-badge').text(item.badge);
                $cmdResults.append($row);
            });
        }

        function executeCommandItem(item) {
            if (!item) {
                return;
            }
            closeCommandPalette();

            var currentTab = $('[data-wpfl-settings-tab]').attr('data-wpfl-settings-tab') || 'overview';

            if (currentTab === item.tab && focusSettingOnCurrentPage(item.key)) {
                return;
            }

            var targetUrl = $('.wpfl-page-navigation a[data-wpfl-tab="' + item.tab + '"]').attr('href');
            if (!targetUrl) {
                return;
            }
            if (item.key && item.key.indexOf('__') !== 0) {
                targetUrl += '&wpfl_focus=' + encodeURIComponent(item.key);
            }
            window.location.href = targetUrl;
        }

        function openCommandPalette() {
            if (!$cmdModal.length) {
                return;
            }
            $cmdModal.prop('hidden', false).addClass('is-open');
            $('body').addClass('wpfl-modal-open');
            $cmdInput.val('');
            renderCommandResults('');
            setTimeout(function () {
                $cmdInput.trigger('focus');
            }, 25);
        }

        function closeCommandPalette() {
            if (!$cmdModal.length || $cmdModal.prop('hidden')) {
                return;
            }
            $cmdModal.removeClass('is-open').prop('hidden', true);
            $('body').removeClass('wpfl-modal-open');
        }

        $(document).on('click', '[data-wpfl-cmd-open]', function (e) {
            e.preventDefault();
            openCommandPalette();
        });

        $(document).on('click', '[data-wpfl-cmd-close]', function (e) {
            e.preventDefault();
            closeCommandPalette();
        });

        $cmdInput.on('input', function () {
            renderCommandResults($(this).val());
        });

        $(document).on('click', '.wpfl-cmd-item', function (e) {
            e.preventDefault();
            var idx = parseInt($(this).attr('data-cmd-index'), 10);
            if (!isNaN(idx) && cmdFilteredItems[idx]) {
                executeCommandItem(cmdFilteredItems[idx]);
            }
        });

        $(document).on('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key && e.key.toLowerCase() === 'k') {
                if ($cmdModal.length) {
                    e.preventDefault();
                    if ($cmdModal.prop('hidden')) {
                        openCommandPalette();
                    } else {
                        closeCommandPalette();
                    }
                }
                return;
            }

            if (!$cmdModal.length || $cmdModal.prop('hidden')) {
                return;
            }

            if (e.key === 'Escape') {
                e.preventDefault();
                closeCommandPalette();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (cmdFilteredItems.length) {
                    cmdSelectedIndex = (cmdSelectedIndex + 1) % cmdFilteredItems.length;
                    $cmdResults.find('.wpfl-cmd-item').removeClass('is-active').eq(cmdSelectedIndex).addClass('is-active')[0].scrollIntoView({ block: 'nearest' });
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (cmdFilteredItems.length) {
                    cmdSelectedIndex = (cmdSelectedIndex - 1 + cmdFilteredItems.length) % cmdFilteredItems.length;
                    $cmdResults.find('.wpfl-cmd-item').removeClass('is-active').eq(cmdSelectedIndex).addClass('is-active')[0].scrollIntoView({ block: 'nearest' });
                }
            } else if (e.key === 'Enter') {
                if (cmdFilteredItems[cmdSelectedIndex]) {
                    e.preventDefault();
                    executeCommandItem(cmdFilteredItems[cmdSelectedIndex]);
                }
            }
        });

        // Speed boosts: one topic panel at a time. Every control stays in the form.
        function activateBoostPanel(id) {
            var $panel = $('[data-wpfl-boost-panels] > .wpfl-boost-panel').filter(function () { return this.id === id; });
            if (!$panel.length || $panel.hasClass('is-active')) {
                return false;
            }
            $panel.addClass('is-active').siblings('.wpfl-boost-panel').removeClass('is-active');
            $('.wpfl-boost-tab').each(function () {
                var selected = this.getAttribute('aria-controls') === id;
                this.setAttribute('aria-selected', String(selected));
                this.tabIndex = selected ? 0 : -1;
                if (selected) {
                    // Scrolls the tab strip only, never the page.
                    this.parentNode.scrollLeft = this.offsetLeft - (this.parentNode.clientWidth - this.offsetWidth) / 2;
                }
            });
            try {
                window.sessionStorage.setItem('wpflBoostPanel', id);
            } catch (err) {
                // Storage can be blocked; the panel still opens.
            }
            return true;
        }

        function showBoostPanelFor(el) {
            return activateBoostPanel($(el).closest('.wpfl-boost-panel').attr('id'));
        }

        (function () {
            var $boosts = $('[data-wpfl-boost-panels]');
            if (!$boosts.length) {
                return;
            }

            $boosts.on('click', '.wpfl-boost-tab', function () {
                activateBoostPanel(this.getAttribute('aria-controls'));
            });

            $boosts.on('keydown', '.wpfl-boost-tab', function (e) {
                var $tabs = $boosts.find('.wpfl-boost-tab');
                var index = $tabs.index(this);
                var step = document.documentElement.dir === 'rtl' ? -1 : 1;
                if (e.key === 'ArrowRight') {
                    index += step;
                } else if (e.key === 'ArrowLeft') {
                    index -= step;
                } else if (e.key === 'Home') {
                    index = 0;
                } else if (e.key === 'End') {
                    index = $tabs.length - 1;
                } else {
                    return;
                }
                e.preventDefault();
                $tabs.eq((index + $tabs.length) % $tabs.length).trigger('click').trigger('focus');
            });

            $boosts.on('change', '.wpfl-v4-boost > .wpfl-option-row input[type="checkbox"]', function () {
                var $panel = $(this).closest('.wpfl-boost-panel');
                var $toggles = $panel.find('.wpfl-v4-boost > .wpfl-option-row input[type="checkbox"]');
                var on = $toggles.filter(':checked').length;
                var $count = $panel.find('[data-wpfl-boost-count]');
                $count.text(($count.attr('data-wpfl-boost-count') || '').replace('%1$s', on).replace('%2$s', $toggles.length));
                $('#' + $panel.attr('id') + '-tab .wpfl-boost-tab-count').text(on);
            });

            // Reopens the panel in use before a save or reload.
            try {
                activateBoostPanel(window.sessionStorage.getItem('wpflBoostPanel'));
            } catch (err) {
                // Storage can be blocked; the first panel stays open.
            }
        })();

        function openLinkedDisclosure() {
            if (window.location.hash === '#wpfl-script-manager') {
                $('details#wpfl-script-manager').prop('open', true);
            }
            var target = document.getElementById(window.location.hash.slice(1));
            if (target) {
                $(target).parents('details').prop('open', true);
                if (showBoostPanelFor(target)) {
                    target.scrollIntoView();
                }
            }
        }
        openLinkedDisclosure();
        $(window).on('hashchange', openLinkedDisclosure);

        // Auto-focus setting when arriving via ?wpfl_focus=<key>
        (function () {
            try {
                var params = new URLSearchParams(window.location.search);
                var focusKey = params.get('wpfl_focus');
                if (focusKey) {
                    setTimeout(function () {
                        focusSettingOnCurrentPage(focusKey);
                    }, 180);
                }
            } catch (err) {
                // ignore
            }
        })();

        // Auto-dismissing Light Popup Toast (Server-rendered + Dynamic JS Trigger)
        (function () {
            var bindToastLifecycle = function ($toast) {
                if (!$toast || !$toast.length) {
                    return;
                }
                var dismissToast = function () {
                    if (!$toast.length || $toast.hasClass('is-hiding')) {
                        return;
                    }
                    $toast.addClass('is-hiding');
                    setTimeout(function () {
                        $toast.remove();
                    }, 260);
                };

                var autoCloseTimer = setTimeout(dismissToast, 4000);

                $toast.on('mouseenter', function () {
                    clearTimeout(autoCloseTimer);
                    $toast.addClass('is-paused');
                });

                $toast.on('mouseleave', function () {
                    $toast.removeClass('is-paused');
                    autoCloseTimer = setTimeout(dismissToast, 2200);
                });

                $toast.on('click', '[data-wpfl-toast-close]', function (e) {
                    e.preventDefault();
                    clearTimeout(autoCloseTimer);
                    dismissToast();
                });
            };

            window.wpflShowToast = function (title, subtitle) {
                $('#wpfl-restore-toast-popup').remove();
                var $newToast = $(
                    '<div class="wpfl-toast-popup" id="wpfl-restore-toast-popup" role="status" aria-live="polite">' +
                        '<div class="wpfl-toast-popup-inner">' +
                            '<span class="wpfl-toast-popup-icon" aria-hidden="true">' +
                                '<span class="dashicons dashicons-yes-alt"></span>' +
                            '</span>' +
                            '<div class="wpfl-toast-popup-copy">' +
                                '<strong class="wpfl-toast-popup-title"></strong>' +
                                '<span class="wpfl-toast-popup-desc"></span>' +
                            '</div>' +
                            '<button type="button" class="wpfl-toast-popup-close" data-wpfl-toast-close aria-label="Dismiss">' +
                                '<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>' +
                            '</button>' +
                        '</div>' +
                        '<div class="wpfl-toast-popup-bar"><span class="wpfl-toast-popup-bar-fill"></span></div>' +
                    '</div>'
                );
                $newToast.find('.wpfl-toast-popup-title').text(title || 'Changes Applied');
                $newToast.find('.wpfl-toast-popup-desc').text(subtitle || '');
                $('body').append($newToast);
                bindToastLifecycle($newToast);
            };

            var $initialToast = $('#wpfl-restore-toast-popup');
            if ($initialToast.length) {
                try {
                    if (window.history && window.history.replaceState) {
                        var url = new URL(window.location.href);
                        var stripped = false;
                        ['backup_restored', 'wizard_completed', 'settings-updated', 'cache', 'css_js_cache', 'preset', 'import_success'].forEach(function (param) {
                            if (url.searchParams.has(param)) {
                                url.searchParams.delete(param);
                                stripped = true;
                            }
                        });
                        if (stripped) {
                            window.history.replaceState({}, document.title, url.toString());
                        }
                    }
                } catch (err) {
                    // ignore
                }
                bindToastLifecycle($initialToast);
            }
        })();

        // Live Interactive 6-Pillar Health Card Controller
        (function () {
            var $healthCard = $('#wpfl-health-card');
            if (!$healthCard.length) {
                return;
            }

            window.wpflUpdateHealthCard = function (health) {
                if (!health) {
                    return;
                }
                var $ring = $('#wpfl-health-ring');
                var $scoreVal = $('#wpfl-health-score-val');
                var $countLabel = $('#wpfl-health-count-label');
                var $headline = $('#wpfl-health-headline');

                $ring.removeClass('is-excellent is-good is-low').addClass(health.ring_class || 'is-good');
                $scoreVal.text((health.score || 0) + '%');
                if (health.count_label) {
                    $countLabel.text(health.count_label);
                }
                if (health.headline) {
                    $headline.text(health.headline);
                }

                if (Array.isArray(health.pillars)) {
                    health.pillars.forEach(function (pillar) {
                        var $item = $healthCard.find('.wpfl-health-pillar[data-pillar-id="' + pillar.id + '"]');
                        if (!$item.length) {
                            return;
                        }
                        var isDone = !!pillar.done;
                        $item.toggleClass('is-done', isDone).toggleClass('is-pending', !isDone);
                        $item.find('.wpfl-health-pillar-icon')
                            .removeClass('dashicons-yes-alt dashicons-plus-alt2 dashicons-update')
                            .addClass(isDone ? 'dashicons-yes-alt' : 'dashicons-plus-alt2');
                        $item.find('.wpfl-health-pillar-state').text(isDone ? 'Active' : 'Enable →');
                    });
                }
            };

            $healthCard.on('click', '[data-wpfl-pillar-toggle]', function (e) {
                e.preventDefault();
                var $btn = $(this);
                var $pillar = $btn.closest('.wpfl-health-pillar');
                if ($pillar.hasClass('is-loading')) {
                    return;
                }
                var pillarId = $btn.attr('data-wpfl-pillar-toggle') || '';
                var nonce = $healthCard.attr('data-nonce') || '';
                var ajaxEndpoint = (typeof ajaxurl !== 'undefined' && ajaxurl) ? ajaxurl : (settings.ajax_url || '');
                if (!pillarId || !nonce || !ajaxEndpoint) {
                    return;
                }

                $pillar.addClass('is-loading');
                $pillar.find('.wpfl-health-pillar-icon')
                    .removeClass('dashicons-yes-alt dashicons-plus-alt2')
                    .addClass('dashicons-update');
                $pillar.find('.wpfl-health-pillar-state').text('Saving...');

                $.post(ajaxEndpoint, {
                    action: 'fastlayer_toggle_health_pillar',
                    nonce: nonce,
                    pillar_id: pillarId
                }).done(function (res) {
                    $pillar.removeClass('is-loading');
                    if (res && res.success && res.data) {
                        if (res.data.health) {
                            window.wpflUpdateHealthCard(res.data.health);
                        }
                        if (res.data.preload_started && typeof window.wpflStartWarmupPolling === 'function') {
                            window.wpflStartWarmupPolling();
                        }
                        if (typeof window.wpflShowToast === 'function' && res.data.message) {
                            window.wpflShowToast(
                                res.data.enabled ? 'Pillar Activated' : 'Pillar Updated',
                                res.data.message
                            );
                        }
                    }
                }).fail(function () {
                    $pillar.removeClass('is-loading');
                });
            });
        })();

        // -----------------------------------------------------------------
        // Settings dependencies and unsaved changes
        // -----------------------------------------------------------------
        (function () {
            var form = document.getElementById('wpfl-tab-settings');
            if (!form) return;

            var $panel = $(form).closest('.wpfl-settings-content');
            var $essentials = $panel.find('.wpfl-essentials input[type="checkbox"]');
            var $status = $panel.find('[data-wpfl-essentials-format]');
            var $unsaved = $(form).find('.wpfl-unsaved-changes');
            var $savebar = $(form).find('.wpfl-savebar');
            var $discard = $(form).find('.wpfl-discard-btn');
            var saved = $(form).serialize();
            // Lets CSS hide the save bar until something changes; without JS it stays visible.
            $savebar.addClass('is-managed');

            // Counts controls whose value differs from the value the page loaded with.
            var countChanged = function () {
                var changed = 0;
                Array.prototype.forEach.call(form.elements, function (el) {
                    if (!el.name || el.disabled || el.type === 'hidden' || el.type === 'submit' || el.type === 'button') {
                        return;
                    }
                    if (el.type === 'checkbox' || el.type === 'radio') {
                        changed += el.checked !== el.defaultChecked ? 1 : 0;
                    } else if (el.tagName === 'SELECT') {
                        changed += Array.prototype.some.call(el.options, function (opt) {
                            return opt.selected !== opt.defaultSelected;
                        }) ? 1 : 0;
                    } else {
                        changed += el.value !== el.defaultValue ? 1 : 0;
                    }
                });
                return changed;
            };

            var refreshSavebar = function () {
                var dirty = $(form).serialize() !== saved;
                var count = dirty ? Math.max(1, countChanged()) : 0;
                $unsaved.prop('hidden', !dirty);
                if (dirty) {
                    var format = count === 1 ? $unsaved.attr('data-one') : $unsaved.attr('data-many');
                    if (format) {
                        $unsaved.text(format.replace('%d', count));
                    }
                }
                $savebar.toggleClass('is-dirty', dirty);
                $discard.prop('hidden', !dirty);
            };

            $discard.on('click', function (event) {
                event.preventDefault();
                var changedEls = Array.prototype.filter.call(form.elements, function (el) {
                    if (el.type === 'checkbox' || el.type === 'radio') {
                        return el.checked !== el.defaultChecked;
                    }
                    return el.name && el.type !== 'hidden' && el.tagName !== 'BUTTON' && el.type !== 'submit' && el.value !== el.defaultValue;
                });
                form.reset();
                changedEls.forEach(function (el) {
                    $(el).trigger('change');
                });
                refreshSavebar();
            });

            $panel.on('input change', '[form="wpfl-tab-settings"]', function () {
                var key = this.getAttribute('data-high-risk-field');
                if (this.hasAttribute('aria-expanded') && key) {
                    this.setAttribute('aria-expanded', String(this.checked));
                    $panel.find('[data-wpfl-option-parent="' + key + '"]').prop('hidden', !this.checked);
                }
                if ($status.length) {
                    var text = $status.attr('data-wpfl-essentials-format')
                        .replace(/%1\$d/g, $essentials.filter(':checked').length)
                        .replace(/%2\$d/g, $essentials.length);
                    $status.text(text);
                }
                refreshSavebar();
            });
        })();

        // -----------------------------------------------------------------
        // Cache analytics and warming status
        // -----------------------------------------------------------------
        (function initWarmupDashboard() {
            var $dash = $('#wpfl-warmup-dashboard');
            var config = window.fastLayerAdmin;
            if (!$dash.length || !config || !config.warmup) {
                return;
            }

            var strings = config.warmup;
            var $lastCompleted = $('#wpfl-warmup-last-completed');
            var $startBtn = $('#wpfl-warmup-start-btn');
            var $startText = $('#wpfl-warmup-start-text');
            var $purgeBtn = $('#wpfl-warmup-purge-btn');
            var $refreshBtn = $('#wpfl-warmup-refresh-btn');
            var $progressBar = $('#wpfl-warmup-progress-bar');
            var $pctLabel = $('#wpfl-warmup-pct-label');
            var $coverageLabel = $('#wpfl-warmup-coverage-label');
            var $badge = $('#wpfl-warmup-badge');
            var $statusText = $('#wpfl-warmup-status-text');
            var $headline = $('#wpfl-warmup-hero-headline');
            var $desc = $('#wpfl-warmup-hero-desc');
            var $queueMsg = $('#wpfl-warmup-queue-msg');
            var $kpiCached = $('#wpfl-kpi-cached');
            var $kpiPending = $('#wpfl-kpi-pending');
            var $kpiSize = $('#wpfl-kpi-size');
            var $filterInput = $('#wpfl-warmup-filter');
            var $tableRows = $('.wpfl-warmup-row');

            var pollTimer = null;
            var isPolling = false;

            var isFetching = false;

            function scheduleNextPoll(delay) {
                if (!isPolling) return;
                if (pollTimer) {
                    clearTimeout(pollTimer);
                    pollTimer = null;
                }
                pollTimer = setTimeout(fetchStatus, delay || 2500);
            }

            function format(template) {
                var values = Array.prototype.slice.call(arguments, 1);
                var next = 0;
                return template.replace(/%%|%(?:(\d+)\$)?s/g, function (token, index) {
                    if (token === '%%') return '%';
                    return values[index ? Number(index) - 1 : next++];
                });
            }

            function updateUI(res) {
                if (!res || !res.view) {
                    return;
                }
                var view = res.view;
                var pct = res.percentage;
                $progressBar.css('width', pct + '%');
                $pctLabel.text(pct + '%');
                $coverageLabel.text(format(strings.coverage, pct));
                $badge.attr('class', 'wpfl-warmup-status-badge ' + view.badge_class);
                $statusText.text(view.badge);
                $startBtn.prop('disabled', view.active || !view.automatic);
                $startText.text(view.button);
                $headline.text(view.headline);
                $desc.text(view.description).prop('hidden', !view.description);
                $lastCompleted.text(view.last_completed).prop('hidden', !view.last_completed);
                $queueMsg.text(view.queue);
                $kpiPending.text(res.pending);
                $kpiCached.text(res.files);
                $kpiSize.text(res.size_formatted);

                if (res.urls && res.urls.length) {
                    var statusMap = Object.create(null);
                    res.urls.forEach(function (item) {
                        statusMap[item.url] = item;
                    });
                    $tableRows.each(function () {
                        var $row = $(this);
                        var item = statusMap[$row.attr('data-url')];
                        if (!item) return;
                        var badgeClass = item.is_excluded ? 'excluded' : (item.is_cached ? 'cached' : (item.in_queue ? 'queue' : 'pending'));
                        var icon = item.is_excluded ? 'minus' : (item.is_cached ? 'yes-alt' : (item.in_queue ? 'clock' : 'marker'));
                        var text = item.is_excluded ? strings.excluded : (item.is_cached ? strings.cached : (item.in_queue ? strings.in_queue : strings.pending));
                        var $statusBadge = $('<span>').addClass('wpfl-badge wpfl-badge-' + badgeClass);
                        $statusBadge.append($('<span>').addClass('dashicons dashicons-' + icon).attr('aria-hidden', 'true'));
                        $statusBadge.append(document.createTextNode(' ' + text));
                        $row.find('[data-col="status"]').empty().append($statusBadge);
                    });
                }

                if (!view.active && isPolling) {
                    stopPolling();
                    if (res.state.status === 'completed' && typeof window.wpflShowToast === 'function') {
                        window.wpflShowToast(strings.completed, strings.completed_details);
                    }
                }
            }

            function fetchStatus() {
                if (isFetching) return;
                var nonce = config.preload_nonce;
                var ajaxUrl = config.ajax_url;

                isFetching = true;
                $.post(ajaxUrl, {
                    action: 'fastlayer_preload_status',
                    nonce: nonce
                }).done(function (response) {
                    isFetching = false;
                    if (response && response.success && response.data) {
                        updateUI(response.data);
                    }
                    if (isPolling) {
                        scheduleNextPoll(2500);
                    }
                }).fail(function () {
                    isFetching = false;
                    if (isPolling) {
                        scheduleNextPoll(5000);
                    }
                });
            }

            function startPolling() {
                if (isPolling) return;
                isPolling = true;
                if ($startBtn.length) {
                    $startBtn.prop('disabled', true);
                    $startText.text(strings.warming);
                }
                if ($badge.length) {
                    $badge.attr('class', 'wpfl-warmup-status-badge is-warming');
                }
                if ($statusText.length) {
                    $statusText.text(strings.warming);
                }
                fetchStatus();
            }

            window.wpflStartWarmupPolling = startPolling;

            function stopPolling() {
                isPolling = false;
                if (pollTimer) {
                    clearTimeout(pollTimer);
                    pollTimer = null;
                }
            }

            // Start Preload Click
            $startBtn.on('click', function (e) {
                e.preventDefault();
                if ($startBtn.prop('disabled')) return;

                $startBtn.prop('disabled', true);
                $startText.text(strings.starting);
                $badge.attr('class', 'wpfl-warmup-status-badge is-warming');
                $statusText.text(strings.warming);

                var nonce = config.preload_nonce;
                var ajaxUrl = config.ajax_url;

                $.post(ajaxUrl, {
                    action: 'fastlayer_manual_preload_ajax',
                    nonce: nonce
                }).done(function (res) {
                    if (res && res.success) {
                        if (typeof window.wpflShowToast === 'function') {
                            window.wpflShowToast(strings.started, strings.started_details);
                        }
                        startPolling();
                    } else {
                        $startBtn.prop('disabled', false);
                        $startText.text(strings.rewarm);
                        var msg = (res && res.data && res.data.message) ? res.data.message : strings.start_error;
                        if (typeof window.wpflShowToast === 'function') {
                            window.wpflShowToast(strings.notice, msg);
                        }
                    }
                }).fail(function () {
                    $startBtn.prop('disabled', false);
                    $startText.text(strings.rewarm);
                });
            });

            // Purge All Cache Click
            $purgeBtn.on('click', function (e) {
                e.preventDefault();
                if (!confirm(strings.purge_confirm)) {
                    return;
                }
                var nonce = config.clear_cache_nonce;
                var ajaxUrl = config.ajax_url;

                $purgeBtn.prop('disabled', true);
                $.post(ajaxUrl, {
                    action: 'fastlayer_clear_cache_ajax',
                    nonce: nonce
                }).done(function (res) {
                    $purgeBtn.prop('disabled', false);
                    if (res && res.success) {
                        if (typeof window.wpflShowToast === 'function') {
                            window.wpflShowToast(strings.purged, strings.purged_details);
                        }
                        if ($startBtn.length) {
                            startPolling();
                        } else {
                            fetchStatus();
                        }
                    }
                }).fail(function () {
                    $purgeBtn.prop('disabled', false);
                });
            });

            // Refresh Button Click
            $refreshBtn.on('click', function (e) {
                e.preventDefault();
                fetchStatus();
                if (typeof window.wpflShowToast === 'function') {
                    window.wpflShowToast(strings.refreshed, strings.refresh_details);
                }
            });

            // Warmup Table Pagination & Search Manager
            var currentPage = 1;
            var pageSize = 25;
            var $pageSizeSelect = $('#wpfl-pagesize-select');
            var $paginationWrap = $('#wpfl-warmup-pagination');
            var $paginationCount = $('#wpfl-pagination-count');
            var $paginationNav = $('#wpfl-pagination-nav');
            var $noMatchRow = $('#wpfl-warmup-no-match');

            function getMatchingRows() {
                var q = $filterInput.length ? $filterInput.val().toLowerCase().trim() : '';
                var matched = [];
                $tableRows.each(function () {
                    var s = $(this).attr('data-search') || '';
                    if (!q || s.indexOf(q) !== -1) {
                        matched.push(this);
                    }
                });
                return { query: q, matched: matched };
            }

            function renderPagination() {
                var totalRows = $tableRows.length;
                if (!totalRows) {
                    if ($paginationWrap.length) $paginationWrap.hide();
                    return;
                }

                var matchResult = getMatchingRows();
                var matchedRows = matchResult.matched;
                var totalMatched = matchedRows.length;
                var q = matchResult.query;

                if (totalMatched === 0) {
                    $tableRows.hide();
                    if ($noMatchRow.length) $noMatchRow.show();
                    if ($paginationCount.length) {
                        $paginationCount.text(q ? strings.no_match : strings.no_urls);
                    }
                    if ($paginationNav.length) $paginationNav.empty();
                    return;
                }

                if ($noMatchRow.length) $noMatchRow.hide();
                if ($paginationWrap.length) $paginationWrap.show();

                var totalPages = Math.ceil(totalMatched / pageSize) || 1;
                if (currentPage > totalPages) {
                    currentPage = totalPages;
                }
                if (currentPage < 1) {
                    currentPage = 1;
                }

                var startIdx = (currentPage - 1) * pageSize;
                var endIdx = Math.min(startIdx + pageSize, totalMatched);

                $tableRows.hide();
                for (var i = startIdx; i < endIdx; i++) {
                    $(matchedRows[i]).show();
                }

                if ($paginationCount.length) {
                    var countText = format(strings.pagination, startIdx + 1, endIdx, totalMatched);
                    if (q && totalMatched !== totalRows) {
                        countText = format(strings.filtered, countText, totalRows);
                    }
                    $paginationCount.text(countText);
                }

                if (!$paginationNav.length) {
                    return;
                }

                $paginationNav.empty();
                if (totalPages <= 1) {
                    return;
                }

                // Prev Button
                var $prevBtn = $('<button type="button" class="wpfl-pagination-btn wpfl-pagination-prev">&laquo;</button>').attr({ title: strings.previous, 'aria-label': strings.previous });
                if (currentPage === 1) {
                    $prevBtn.prop('disabled', true);
                } else {
                    $prevBtn.on('click', function (e) {
                        e.preventDefault();
                        currentPage--;
                        renderPagination();
                    });
                }
                $paginationNav.append($prevBtn);

                // Smart page numbers calculation
                var maxVisible = 5;
                var startPage = Math.max(1, currentPage - 2);
                var endPage = Math.min(totalPages, startPage + maxVisible - 1);
                if (endPage - startPage < maxVisible - 1) {
                    startPage = Math.max(1, endPage - maxVisible + 1);
                }

                if (startPage > 1) {
                    var $firstBtn = $('<button type="button" class="wpfl-pagination-btn">1</button>').on('click', function (e) {
                        e.preventDefault();
                        currentPage = 1;
                        renderPagination();
                    });
                    $paginationNav.append($firstBtn);
                    if (startPage > 2) {
                        $paginationNav.append('<span class="wpfl-pagination-ellipsis">&hellip;</span>');
                    }
                }

                for (var p = startPage; p <= endPage; p++) {
                    (function (pageNum) {
                        var $numBtn = $('<button type="button" class="wpfl-pagination-btn">' + pageNum + '</button>');
                        if (pageNum === currentPage) {
                            $numBtn.addClass('is-active');
                        } else {
                            $numBtn.on('click', function (e) {
                                e.preventDefault();
                                currentPage = pageNum;
                                renderPagination();
                            });
                        }
                        $paginationNav.append($numBtn);
                    })(p);
                }

                if (endPage < totalPages) {
                    if (endPage < totalPages - 1) {
                        $paginationNav.append('<span class="wpfl-pagination-ellipsis">&hellip;</span>');
                    }
                    var $lastBtn = $('<button type="button" class="wpfl-pagination-btn">' + totalPages + '</button>').on('click', function (e) {
                        e.preventDefault();
                        currentPage = totalPages;
                        renderPagination();
                    });
                    $paginationNav.append($lastBtn);
                }

                // Next Button
                var $nextBtn = $('<button type="button" class="wpfl-pagination-btn wpfl-pagination-next">&raquo;</button>').attr({ title: strings.next, 'aria-label': strings.next });
                if (currentPage === totalPages) {
                    $nextBtn.prop('disabled', true);
                } else {
                    $nextBtn.on('click', function (e) {
                        e.preventDefault();
                        currentPage++;
                        renderPagination();
                    });
                }
                $paginationNav.append($nextBtn);
            }

            // Page Size Change
            if ($pageSizeSelect.length) {
                $pageSizeSelect.on('change', function () {
                    pageSize = parseInt($(this).val(), 10) || 25;
                    currentPage = 1;
                    renderPagination();
                });
            }

            // Filter Table Search
            $filterInput.on('input', function () {
                currentPage = 1;
                renderPagination();
            });

            // Initial render
            renderPagination();

            // Auto-start polling if active on page load
            if ($dash.attr('data-is-active') === '1') {
                startPolling();
            }
        })();

        // -----------------------------------------------------------------
        // 3-Step Quick Setup Onboarding Modal
        // -----------------------------------------------------------------
        (function () {
            var $modal = $('#wpfl-onboarding-modal');
            if (!$modal.length) {
                return;
            }
            var ajaxUrl = window.fastLayerAdmin && window.fastLayerAdmin.ajax_url ? window.fastLayerAdmin.ajax_url : 'admin-ajax.php';
            var presetNonce = window.fastLayerAdmin && window.fastLayerAdmin.preset_nonce ? window.fastLayerAdmin.preset_nonce : '';

            var errorTitle = window.fastLayerAdmin && window.fastLayerAdmin.preset_error_title ? window.fastLayerAdmin.preset_error_title : 'Failed to Apply Preset';

            function showStep(step) {
                $modal.attr('data-wpfl-step', step);
                $modal.find('.wpfl-onboarding-step').hide();
                $modal.find('.wpfl-onboarding-step[data-step="' + step + '"]').show();
            }

            function dismissOnboarding() {
                $modal.removeClass('is-open').hide();
                $(document).off('keydown.wpflOnboarding');
                dismissOnboardingRequest();
            }

            $modal.on('click', '[data-wpfl-onboarding-dismiss]', function (e) {
                e.preventDefault();
                dismissOnboarding();
            });

            $(document).on('keydown.wpflOnboarding', function (e) {
                if (e.key === 'Escape' && $modal.attr('data-wpfl-step') !== '2') {
                    dismissOnboarding();
                }
            });

            $modal.find('.wpfl-onboarding-choose').first().trigger('focus');

            $modal.on('click', '.wpfl-onboarding-choose', function (e) {
                e.preventDefault();
                var presetKey = $(this).data('preset');
                $modal.find('.wpfl-onb-error').remove();
                showStep(2);

                // Only a saved profile counts as done; on failure the visitor can pick again.
                $.post(ajaxUrl, {
                    action: 'fastlayer_apply_preset_ajax',
                    preset: presetKey,
                    nonce: presetNonce
                }).done(function (response) {
                    if (response && response.success) {
                        dismissOnboardingRequest();
                        showStep(3);
                        return;
                    }
                    showError(response && response.data && response.data.message);
                }).fail(function (xhr) {
                    showError(xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message);
                });
            });

            function dismissOnboardingRequest() {
                if (presetNonce) {
                    $.post(ajaxUrl, {
                        action: 'fastlayer_dismiss_onboarding',
                        nonce: presetNonce
                    });
                }
            }

            function showError(message) {
                showStep(1);
                $('<p class="wpfl-onb-error" role="alert"></p>')
                    .text(errorTitle + (message ? ': ' + message : '.'))
                    .insertBefore($modal.find('.wpfl-onb-choices'));
            }
        })();
    });
})(jQuery);

/* -------------------------------------------------------------------------
 * Colour scheme (Dark / Light Theme Switcher)
 *
 * Toggles data-wpfl-theme between dark and light, syncing with localStorage.
 * ------------------------------------------------------------------------- */
(function () {
    var STORAGE_KEY = 'fastlayer-admin-theme';
    var root = document.documentElement;

    function storedPreference() {
        try {
            var value = window.localStorage.getItem(STORAGE_KEY);
            return value === 'dark' || value === 'light' ? value : 'auto';
        } catch (e) {
            return 'auto';
        }
    }

    function resolvedTheme(preference) {
        return preference === 'dark' ? 'dark' : 'light';
    }

    function apply() {
        var preference = storedPreference();
        var theme = resolvedTheme(preference);

        root.setAttribute('data-wpfl-theme', theme);
        root.style.colorScheme = theme;

        Array.prototype.forEach.call(document.querySelectorAll('.wpfl-wrap'), function (wrap) {
            wrap.setAttribute('data-wpfl-theme', theme);
        });

        var strings = window.fastLayerAdmin || {};
        var label = theme === 'dark' ? strings.switch_to_light_theme : strings.switch_to_dark_theme;
        Array.prototype.forEach.call(document.querySelectorAll('[data-wpfl-theme-toggle]'), function (button) {
            if (label) {
                button.setAttribute('title', label);
                button.setAttribute('aria-label', label);
            }
            button.setAttribute('data-wpfl-pref', preference);
        });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-wpfl-theme-toggle]') : null;
        if (!button) {
            return;
        }
        event.preventDefault();
        var currentTheme = resolvedTheme(storedPreference());
        var next = currentTheme === 'dark' ? 'light' : 'dark';
        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch (e) {
            // Private mode fallback: the toggle still updates the active page view.
        }
        apply();
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', apply);
    } else {
        apply();
    }
})();

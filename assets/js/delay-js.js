(function () {
  var cfg = window.fastLayerDelayConfig;
  if (!cfg || window.__fastLayerSmartDelayInit) {
    return;
  }
  window.__fastLayerSmartDelayInit = true;

  var startedAt = Date.now();
  var restored = false;
  var fallbackTimer = 0;
  var flushTimer = 0;
  var pendingClickTarget = null;
  var replayingClick = false;
  var selector = 'script[type="text/wp-fastlayer-delay"],script[type="wp-fastlayer-delay"]';
  var FLUSH_AFTER = 15000;

  var capturedDocListeners = [];
  var capturedWinListeners = [];
  var origDocAdd = document.addEventListener;
  var origWinAdd = window.addEventListener;
  var listenersWrapped = false;

  function log(label, payload) {
    if (!cfg.debug || !window.console) {
      return;
    }
    if (window.console.groupCollapsed) {
      window.console.groupCollapsed((cfg.prefix || '[WP FastLayer Delay]') + ' ' + label);
    }
    if (typeof payload !== 'undefined') {
      try {
        window.console.log(payload);
      } catch (e) {}
    }
    if (window.console.groupEnd) {
      window.console.groupEnd();
    }
  }

  function wrapEventRegistration() {
    if (listenersWrapped) {
      return;
    }
    listenersWrapped = true;

    document.addEventListener = function (type, listener, options) {
      if ((type === 'DOMContentLoaded' || type === 'readystatechange') && typeof listener === 'function') {
        capturedDocListeners.push({ type: type, fn: listener });
        return;
      }
      return origDocAdd.call(document, type, listener, options);
    };

    window.addEventListener = function (type, listener, options) {
      if ((type === 'load' || type === 'pageshow' || type === 'DOMContentLoaded') && typeof listener === 'function') {
        capturedWinListeners.push({ type: type, fn: listener });
        return;
      }
      return origWinAdd.call(window, type, listener, options);
    };
  }

  function unwrapAndReplayListeners() {
    if (listenersWrapped) {
      document.addEventListener = origDocAdd;
      window.addEventListener = origWinAdd;
      listenersWrapped = false;
    }

    var i;
    for (i = 0; i < capturedDocListeners.length; i++) {
      try {
        capturedDocListeners[i].fn.call(document, { type: capturedDocListeners[i].type, target: document });
      } catch (e) {}
    }
    capturedDocListeners = [];

    for (i = 0; i < capturedWinListeners.length; i++) {
      try {
        capturedWinListeners[i].fn.call(window, { type: capturedWinListeners[i].type, target: window });
      } catch (e) {}
    }
    capturedWinListeners = [];

    if (window.jQuery && typeof window.jQuery.ready === 'function' && window.jQuery.isReady === false) {
      try {
        window.jQuery.ready(true);
      } catch (e) {}
    }
  }

  function shouldCaptureClick(event) {
    if (!cfg.clickReplay || replayingClick || !event || event.type !== 'click' || !event.target) {
      return false;
    }
    var target = event.target;
    if (target.closest) {
      var link = target.closest('a[href]');
      if (link) {
        var href = (link.getAttribute('href') || '').trim();
        if (href && href !== '#' && href.indexOf('javascript:') !== 0) {
          return false;
        }
      }
      if (target.closest('button[type="submit"], input[type="submit"]')) {
        return false;
      }
    }
    return true;
  }

  function copyAttributes(from, to) {
    var attrs = from && from.attributes ? from.attributes : [];
    for (var i = 0; i < attrs.length; i++) {
      var attr = attrs[i];
      if (!attr || !attr.name) {
        continue;
      }
      if (
        attr.name === 'type' ||
        attr.name === 'data-wpfl-src' ||
        attr.name === 'data-wpfl-type' ||
        attr.name === 'data-wpfl-delayed' ||
        attr.name === 'data-wpfl-restored'
      ) {
        continue;
      }
      to.setAttribute(attr.name, attr.value);
    }
  }

  function isExternal(node) {
    return !!node.getAttribute('data-wpfl-src');
  }

  function blockPriority(node) {
    var value = parseInt(node.getAttribute('data-wpfl-priority'), 10);
    return isNaN(value) ? 0 : value;
  }

  function collectQueue() {
    var nodes = document.querySelectorAll(selector);
    var list = [];
    for (var i = 0; i < nodes.length; i++) {
      list.push({ node: nodes[i], order: i });
    }
    list.sort(function (a, b) {
      var pa = blockPriority(a.node);
      var pb = blockPriority(b.node);
      if (pa !== pb) {
        return pa < pb ? -1 : 1;
      }
      return a.order - b.order;
    });
    return list;
  }

  function getExcludedScripts() {
    return document.querySelectorAll('script[data-wpfl-delay-excluded="1"]');
  }

  function removeListeners() {
    var events = cfg.events || [];
    for (var i = 0; i < events.length; i++) {
      window.removeEventListener(events[i], onFirstInteraction, true);
    }
  }

  function restoreBlock(node, onDone) {
    if (!node || node.getAttribute('data-wpfl-restored') === '1' || !node.parentNode) {
      return null;
    }
    var scriptEl = document.createElement('script');
    copyAttributes(node, scriptEl);
    var source = node.getAttribute('data-wpfl-src') || '';
    var originalType = node.getAttribute('data-wpfl-type') || '';
    if (originalType) {
      scriptEl.setAttribute('type', originalType);
    }
    scriptEl.setAttribute('data-wpfl-restored', '1');
    node.setAttribute('data-wpfl-restored', '1');
    if (source) {
      scriptEl.removeAttribute('async');
      scriptEl.removeAttribute('defer');
      scriptEl.async = false;
      scriptEl.onload = onDone;
      scriptEl.onerror = onDone;
      scriptEl.setAttribute('src', source);
    } else {
      scriptEl.text = node.textContent || node.innerText || '';
    }
    node.parentNode.replaceChild(scriptEl, node);
    return {
      src: source,
      handle: node.getAttribute('data-wpfl-handle') || 'inline',
      slot: node.getAttribute('data-wpfl-slot') || 'script',
      external: !!source
    };
  }

  function replayCapturedClick() {
    if (!pendingClickTarget) {
      return;
    }
    var target = pendingClickTarget;
    pendingClickTarget = null;
    if (document.contains(target) && typeof target.click === 'function') {
      replayingClick = true;
      try {
        target.click();
      } catch (e) {}
      replayingClick = false;
    }
  }

  function restoreAll(reason) {
    if (restored) {
      return;
    }
    restored = true;
    removeListeners();
    if (fallbackTimer) {
      window.clearTimeout(fallbackTimer);
    }

    var list = collectQueue();
    var executed = 0;
    var totalExternals = 0;
    var restoredCount = 0;
    var finished = false;
    var waiters = [];
    var i;

    wrapEventRegistration();

    function finish() {
      if (finished) {
        return;
      }
      finished = true;
      if (flushTimer) {
        window.clearTimeout(flushTimer);
      }
      unwrapAndReplayListeners();
      var elapsed = Date.now() - startedAt;
      log('execution_timing', { reason: reason, delayMs: elapsed, restored: restoredCount });
      try {
        document.dispatchEvent(
          new CustomEvent('wp-fastlayer:delay-restored', {
            detail: { reason: reason, restored: restoredCount, delayMs: elapsed }
          })
        );
      } catch (e) {}
      replayCapturedClick();
    }

    function maybeFinish() {
      if (executed >= totalExternals && waiters.length === 0) {
        finish();
      }
    }

    function runInline(item) {
      var info = restoreBlock(item.node, null);
      if (!info) {
        return;
      }
      restoredCount++;
      log('restored_inline', info);
    }

    function release() {
      while (waiters.length && executed >= waiters[0].need) {
        runInline(waiters.shift());
      }
    }

    function onExternalDone() {
      executed++;
      release();
      maybeFinish();
    }

    for (i = 0; i < list.length; i++) {
      if (isExternal(list[i].node)) {
        totalExternals++;
      }
      list[i].need = totalExternals;
    }
    for (i = 0; i < list.length; i++) {
      if (!isExternal(list[i].node)) {
        waiters.push(list[i]);
      }
    }
    for (i = 0; i < list.length; i++) {
      if (!isExternal(list[i].node)) {
        continue;
      }
      var info = restoreBlock(list[i].node, onExternalDone);
      if (info) {
        restoredCount++;
        log('restored_script', info);
      } else {
        onExternalDone();
      }
    }

    flushTimer = window.setTimeout(function () {
      executed = totalExternals;
      release();
      maybeFinish();
    }, FLUSH_AFTER);

    release();
    maybeFinish();
  }

  function onFirstInteraction(event) {
    if (shouldCaptureClick(event)) {
      pendingClickTarget = event.target;
      event.preventDefault();
    }
    restoreAll(event && event.type ? event.type : 'interaction');
  }

  var events = cfg.events || ['scroll', 'mousemove', 'click', 'touchstart', 'keydown'];
  for (var i = 0; i < events.length; i++) {
    var eventName = events[i];
    var listenerOptions =
      eventName === 'scroll' || eventName === 'mousemove' || eventName === 'touchstart'
        ? { capture: true, passive: true, once: true }
        : { capture: true, once: true };
    window.addEventListener(eventName, onFirstInteraction, listenerOptions);
  }

  fallbackTimer = window.setTimeout(function () {
    restoreAll('timeout');
  }, Math.max(1000, parseInt(cfg.timeout, 10) || 6000));

  var queued = collectQueue();
  var queuedHandles = [];
  for (var q = 0; q < queued.length; q++) {
    queuedHandles.push(queued[q].node.getAttribute('data-wpfl-handle') || 'inline');
  }
  var excluded = getExcludedScripts();
  var excludedHandles = [];
  for (var x = 0; x < excluded.length; x++) {
    excludedHandles.push(excluded[x].getAttribute('data-wpfl-handle') || 'unknown');
  }
  log('delayed_scripts', { count: queued.length, handles: queuedHandles });
  log('excluded_scripts', { count: excluded.length, handles: excludedHandles });
  log('engine_initialized', { events: events, timeout: cfg.timeout, clickReplay: !!cfg.clickReplay });
})();

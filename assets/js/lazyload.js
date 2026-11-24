(function () {
  function loadImage(img) {
    var realSrcset = img.getAttribute('data-srcset');
    var realSizes = img.getAttribute('data-sizes');
    var realSrc = img.getAttribute('data-src');

    if (realSrcset) {
      img.setAttribute('srcset', realSrcset);
      img.removeAttribute('data-srcset');
    }
    if (realSizes) {
      img.setAttribute('sizes', realSizes);
      img.removeAttribute('data-sizes');
    }
    if (realSrc) {
      img.setAttribute('src', realSrc);
      img.removeAttribute('data-src');
    }

    img.classList.remove('lazyload');
    img.classList.add('loaded');
  }

  function isSafeUrl(url) {
    if (!url || typeof url !== 'string') {
      return false;
    }
    var trimmed = url.replace(/[\u0000-\u0020]+/g, '').toLowerCase();
    return (
      trimmed.indexOf('javascript:') !== 0 &&
      trimmed.indexOf('vbscript:') !== 0 &&
      trimmed.indexOf('data:text/html') !== 0
    );
  }

  function loadIframe(frame) {
    var realSrc = frame.getAttribute('data-wpfl-src');
    if (realSrc && isSafeUrl(realSrc)) {
      frame.setAttribute('src', realSrc);
      frame.removeAttribute('data-wpfl-src');
    }
    frame.classList.remove('wpfl-lazyload-iframe');
    frame.classList.add('wpfl-lazyload-loaded');
  }

  function loadVideo(video) {
    if (video.getAttribute('data-wpfl-autoplay') === '1') {
      video.removeAttribute('data-wpfl-autoplay');
      video.setAttribute('preload', 'auto');
      try {
        var playPromise = video.play();
        if (playPromise && typeof playPromise.catch === 'function') {
          playPromise.catch(function () {});
        }
      } catch (e) {}
    }
    video.classList.remove('wpfl-lazyload-video');
    video.classList.add('wpfl-lazyload-loaded');
  }

  function loadBackground(el) {
    var bgUrl = el.getAttribute('data-wpfl-bg');
    if (bgUrl && isSafeUrl(bgUrl)) {
      var safeUrl = bgUrl.replace(/["'()\\]/g, '\\$&');
      el.style.backgroundImage = 'url("' + safeUrl + '")';
      el.removeAttribute('data-wpfl-bg');
    }
    el.classList.remove('wpfl-lazy-bg');
    el.classList.add('wpfl-lazy-bg-loaded');
  }

  function hydrateElement(el) {
    var tag = el.tagName ? el.tagName.toLowerCase() : '';
    if (tag === 'img' && (el.hasAttribute('data-src') || el.hasAttribute('data-srcset'))) {
      loadImage(el);
    } else if (tag === 'iframe' && el.hasAttribute('data-wpfl-src')) {
      loadIframe(el);
    } else if (tag === 'video' && el.classList.contains('wpfl-lazyload-video')) {
      loadVideo(el);
    }
    if (el.hasAttribute('data-wpfl-bg')) {
      loadBackground(el);
    }
  }

  function initLazyload() {
    var targets = document.querySelectorAll(
      'img[data-src], img[data-srcset], iframe[data-wpfl-src], video.wpfl-lazyload-video, [data-wpfl-bg]'
    );

    if (!targets.length) {
      return;
    }

    if ('IntersectionObserver' in window) {
      var observer = new IntersectionObserver(
        function (entries, obs) {
          for (var i = 0; i < entries.length; i++) {
            if (entries[i].isIntersecting) {
              hydrateElement(entries[i].target);
              obs.unobserve(entries[i].target);
            }
          }
        },
        {
          rootMargin: '200px 0px',
          threshold: 0.01
        }
      );

      for (var i = 0; i < targets.length; i++) {
        observer.observe(targets[i]);
      }
    } else {
      for (var j = 0; j < targets.length; j++) {
        hydrateElement(targets[j]);
      }
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLazyload);
  } else {
    initLazyload();
  }
})();

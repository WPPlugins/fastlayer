(function () {
  var preconnected = {};

  function isAllowedVideoEmbedUrl(rawUrl) {
    try {
      var u = new URL(rawUrl);
      if (u.protocol !== 'https:' && u.protocol !== 'http:') {
        return false;
      }
      var host = u.hostname.toLowerCase();
      return (
        host === 'youtube.com' ||
        host === 'www.youtube.com' ||
        host === 'youtube-nocookie.com' ||
        host === 'www.youtube-nocookie.com' ||
        host === 'player.vimeo.com'
      );
    } catch (e) {
      return false;
    }
  }

  function preconnectOrigin(embedUrl) {
    if (!isAllowedVideoEmbedUrl(embedUrl)) {
      return;
    }
    try {
      var u = new URL(embedUrl);
      if (preconnected[u.origin]) {
        return;
      }
      preconnected[u.origin] = true;
      var link = document.createElement('link');
      link.rel = 'preconnect';
      link.href = u.origin;
      document.head.appendChild(link);
    } catch (e) {}
  }

  function activateFacade(facade) {
    if (!facade || facade.getAttribute('data-wpfl-activated') === '1') {
      return;
    }
    var embedSrc = facade.getAttribute('data-wpfl-embed-src');
    if (!embedSrc || !isAllowedVideoEmbedUrl(embedSrc)) {
      return;
    }
    facade.setAttribute('data-wpfl-activated', '1');

    var sep = embedSrc.indexOf('?') === -1 ? '?' : '&';
    var finalSrc = embedSrc.indexOf('autoplay=') === -1 ? embedSrc + sep + 'autoplay=1' : embedSrc;

    var iframe = document.createElement('iframe');
    iframe.setAttribute('src', finalSrc);
    iframe.setAttribute('title', facade.getAttribute('data-wpfl-title') || 'Video player');
    iframe.setAttribute(
      'allow',
      'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share'
    );
    iframe.setAttribute('allowfullscreen', '');
    iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    iframe.style.width = '100%';
    iframe.style.height = '100%';
    iframe.style.border = '0';
    iframe.style.position = 'absolute';
    iframe.style.inset = '0';

    facade.innerHTML = '';
    facade.appendChild(iframe);
  }

  document.addEventListener(
    'pointerover',
    function (event) {
      var facade = event.target && event.target.closest ? event.target.closest('.wpfl-yt-facade') : null;
      if (facade) {
        preconnectOrigin(facade.getAttribute('data-wpfl-embed-src') || '');
      }
    },
    { passive: true }
  );

  document.addEventListener('click', function (event) {
    var facade = event.target && event.target.closest ? event.target.closest('.wpfl-yt-facade') : null;
    if (!facade) {
      return;
    }
    event.preventDefault();
    activateFacade(facade);
  });
})();

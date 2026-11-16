(function() {
  function initLazyload() {
    if ('IntersectionObserver' in window) {
      var lazyImages = document.querySelectorAll('img[data-src]');

      var imageObserver = new IntersectionObserver(function(entries, observer) {
        entries.forEach(function(entry) {
          if (entry.isIntersecting) {
            var img = entry.target;
            var realSrc = img.getAttribute('data-src');
            if (realSrc) {
              img.src = realSrc;
            }
            img.classList.remove('lazyload');
            img.classList.add('loaded');
            imageObserver.unobserve(img);
          }
        });
      }, {
        rootMargin: '100px 0px',
        threshold: 0.01
      });

      lazyImages.forEach(function(img) {
        imageObserver.observe(img);
      });
    } else {
      var lazyImages = document.querySelectorAll('img[data-src]');
      lazyImages.forEach(function(img) {
        var realSrc = img.getAttribute('data-src');
        if (realSrc) {
          img.src = realSrc;
        }
        img.classList.remove('lazyload');
        img.classList.add('loaded');
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLazyload);
  } else {
    initLazyload();
  }
})();

/**
 * The previews of our widgets in Elementor's editor: each one is a frame that says
 * how tall its content is. Loaded in Elementor's preview only.
 */
(function () {
    'use strict';

    window.addEventListener('message', function (event) {
        var said = event.data && event.data.medbeafgalleryPreviewHeight;
        if (typeof said !== 'number' || !(said > 0)) {
            return;
        }
        Array.prototype.forEach.call(document.querySelectorAll('iframe.medbeafgallery-embed-frame'), function (frame) {
            if (frame.contentWindow === event.source) {
                frame.style.height = Math.min(said, 2000) + 'px';
                frame.style.background = 'none'; // Grey until it is there.
            }
        });
    });
})();

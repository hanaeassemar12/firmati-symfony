(function ($) {
    'use strict';
    $(document).on('click', '.collapse-link', function (e) {
        e.preventDefault();
        var ibox = $(this).closest('.ibox');
        var content = ibox.find('.ibox-content');
        content.toggleClass('collapsed');
        $(this).toggleClass('collapsed');
    });
})(jQuery);

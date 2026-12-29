(function($) { // Avoid conflicts with other libraries

	'use strict';

	// Hide the report button of a post or private message once it has been reported.
	// A class, not an id: phpBB copies the buttons into the menu it shows on phones
	phpbb.addAjaxCallback('reporttosfs', function(data) {
		if (typeof data.postid !== 'undefined') {
			$('.sfs-report-' + data.postid).hide();
			phpbb.closeDarkenWrapper(5000);
		}
	});

})(jQuery);

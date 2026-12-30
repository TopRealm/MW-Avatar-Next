(()=>{
	"use strict";

	const username = mw.config.get('wgRelevantUserName');
	if (!username) return;

	function newAvatarImg() {
		const img = document.createElement('img');
		img.className = 'userlink-avatar';
		img.style.width = '2.2rem';
		img.style.height = '2.2rem';
		img.style.borderRadius = '5px';
		img.src = `${mw.config.get('wgMWAvatarNextUrl')}?user=${encodeURIComponent(username)}`;
		return img;
	}

	const pageTitleMain = document.querySelectorAll('.mw-page-title-main');
	if (pageTitleMain.length === 0) {
		const firstHeading = document.getElementById('firstHeading');
		if (!firstHeading) return;
		const img = newAvatarImg();
		firstHeading.insertBefore(img, firstHeading.firstChild);
	};
	
	for (let i = 0; i < pageTitleMain.length; i++) {
		const img = newAvatarImg();
		const pageTitle = pageTitleMain[i].parentElement;
		pageTitle.insertBefore(img, pageTitle.firstChild);
	}
})();

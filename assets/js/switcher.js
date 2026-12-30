document.addEventListener('change', (event) => {
	if (event.target.matches('select.pll-switcher-select') && event.target.value) {
		window.location.href = event.target.value;
	}
});

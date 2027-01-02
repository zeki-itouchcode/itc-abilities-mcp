/* Server-rendered forms remain usable without JavaScript. */
( () => {
	const setup = document.getElementById( 'itcabmc-setup' );
	if ( ! setup ) return;

	const person = setup.querySelector( '#itcabmc-person' );
	const pending = setup.querySelector( '[data-setup-pending]' );
	const panels = setup.querySelectorAll( '.itcabmc-person, #itcabmc-presets, #itcabmc-simulator' );
	const choices = setup.querySelector( '[data-setup-choices]' );
	const advanced = choices?.querySelector( '[data-setup-choice]' );
	const custom = setup.querySelector( '[data-setup-custom]' );
	const review = setup.querySelector( '[data-setup-review]' );
	const session = setup.querySelector( '[data-setup-session] select' );
	const results = setup.querySelector( '[data-setup-results]' );

	// Hide a previous review whenever it no longer describes the selected options.
	const update = () => {
		const switching = person.tagName === 'SELECT'
			? ! person.selectedOptions[0]?.defaultSelected
			: person.value.trim() !== person.defaultValue;
		pending.hidden = ! switching;
		for ( const panel of panels ) panel.hidden = switching;

		if ( choices && custom ) {
			custom.hidden = choices.elements.itcabmc_preset.value !== 'custom';
			custom.disabled = custom.hidden;
			const selected = choices.querySelector( '.itcabmc-advanced input[type=radio]:checked' );
			if ( advanced ) advanced.textContent = selected ? ' · ' + selected.closest( 'label' ).querySelector( 'strong' ).textContent : '';
			if ( review ) {
				const changed = Array.from( choices.querySelectorAll( 'input:enabled' ) )
					.some( input => input.checked !== input.defaultChecked );
				review.hidden = changed;
				const confirm = review.querySelector( '[name=itcabmc_confirm]' );
				if ( ( changed || switching ) && confirm ) confirm.checked = false;
			}
		}
		if ( session && results ) {
			results.hidden = ! session.selectedOptions[0]?.defaultSelected;
		}
	};

	const openStep = () => {
		const target = document.getElementById( window.location.hash.slice( 1 ) );
		const step = target?.closest( '.itcabmc-setup > .itcabmc-step' );
		if ( step ) step.open = true;
	};

	person.addEventListener( 'input', update );
	choices?.addEventListener( 'change', update );
	session?.addEventListener( 'change', update );
	window.addEventListener( 'pageshow', update );
	window.addEventListener( 'hashchange', openStep );
	openStep();
	update();
} )();

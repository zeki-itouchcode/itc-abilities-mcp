/* Keep selected items visible when a search replaces the list. Native fields also work offline. */
( () => {
	const form = document.querySelector( '[data-itc-assignment]' );
	if ( ! form ) return;
	const { connection, mode, items } = form.elements;
	const sync = () => {
		const readOnly = connection.selectedOptions[0]?.dataset.propose === '0';
		mode.querySelector( '[value=propose]' ).disabled = readOnly;
		if ( readOnly ) mode.value = 'inspect';
		form.querySelector( '[data-itc-readonly]' ).hidden = ! readOnly;
		form.querySelector( '[data-itc-suggestions]' ).hidden = mode.value !== 'propose';
	};
	mode.addEventListener( 'change', sync );
	connection.addEventListener( 'change', sync );
	items.addEventListener( 'invalid', () => { items.closest( 'details' ).open = true; } );
	sync();

	const box = form.querySelector( '[data-itc-search]' );
	const search = box.querySelector( 'input' );
	const status = box.querySelector( '[role=status]' );
	const list = form.querySelector( '.itc-choose' );
	const picked = form.querySelector( '[data-itc-selected]' );
	const recent = Array.from( list.children, label => ( {
		id: Number( label.querySelector( 'input' ).value ), label: label.textContent.trim(),
	} ) );
	const initial = status.textContent;
	const selected = () => new Set( Array.from( picked.querySelectorAll( 'input' ), input => Number( input.value ) ) );
	form.addEventListener( 'submit', event => {
		if ( box.hidden ) return;
		const ids = selected();
		for ( const id of items.value.split( /[ ,]+/ ) ) if ( id ) ids.add( Number( id ) );
		if ( ids.size > 0 && ids.size <= 20 ) return;
		event.preventDefault();
		const messages = form.querySelector( '.itc-picker' ).dataset;
		status.textContent = ids.size ? messages.limit : messages.required;
		search.focus();
	} );
	const render = rows => {
		const ids = selected();
		list.replaceChildren();
		for ( const row of rows ) {
			if ( ids.has( row.id ) ) continue;
			const label = document.createElement( 'label' );
			const input = document.createElement( 'input' );
			input.type = 'checkbox';
			input.name = 'pick[]';
			input.value = row.id;
			label.append( input, ' ' + row.label );
			list.append( label );
		}
	};
	const pin = input => {
		const focused = document.activeElement === input;
		( input.checked ? picked : list ).prepend( input.closest( 'label' ) );
		if ( focused ) input.focus( { preventScroll: true } );
	};
	for ( const input of list.querySelectorAll( ':checked' ) ) pin( input );
	form.addEventListener( 'change', event => {
		if ( event.target.name === 'pick[]' ) pin( event.target );
	} );
	if ( ! window.ajaxurl || ! window.fetch ) return;
	box.hidden = false;
	let sequence = 0;
	let timer;
	search.addEventListener( 'keydown', event => {
		if ( event.key === 'Enter' ) event.preventDefault();
	} );
	search.addEventListener( 'input', () => {
		const title = search.value.trim();
		const current = ++sequence;
		clearTimeout( timer );
		if ( ! title ) {
			status.textContent = initial;
			render( recent );
			return;
		}
		status.textContent = status.dataset.busy;
		list.replaceChildren();
		timer = setTimeout( async () => {
			try {
				const response = await fetch( window.ajaxurl, {
					method: 'POST', mode: 'same-origin',
					body: new URLSearchParams( { action: 'itcabmc_find_items', _ajax_nonce: search.dataset.nonce, title } ),
				} );
				const result = await response.json();
				if ( current !== sequence ) return;
				if ( ! response.ok || ! result.success || ! Array.isArray( result.data ) ) throw new Error();
				render( result.data );
				status.textContent = result.data.length ? '' : status.dataset.empty;
			} catch {
				if ( current === sequence ) status.textContent = status.dataset.error;
			}
		}, 250 );
	} );
} )();

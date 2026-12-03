for ( const panel of document.querySelectorAll( '[data-mcp-copy]' ) ) {
	const button = panel.querySelector( 'button' );
	const source = panel.querySelector( 'input, code' );
	const status = panel.querySelector( '[role=status]' );
	button.hidden = false;
	button.addEventListener( 'click', async () => {
		try {
			await navigator.clipboard.writeText( source.value ?? source.textContent );
			status.textContent = status.dataset.copied;
		} catch {
			if ( source instanceof HTMLInputElement ) {
				source.focus();
				source.select();
			} else {
				window.getSelection()?.selectAllChildren( source );
			}
			status.textContent = status.dataset.failed;
		}
	} );
}

document.addEventListener( 'submit', async ( event ) => {
	const form = event.target;
	if ( ! form.matches( '[data-role-settings]' ) ) return;
	event.preventDefault();
	if ( form.inert ) return;
	const status = form.querySelector( '[data-save-status]' );
	const data = new FormData( form );
	const scroll = window.scrollY;
	form.inert = true;
	try {
		const response = await fetch( form.getAttribute( 'action' ), { method: 'POST', body: data } );
		if ( response.status === 409 ) throw new Error( 'role-changed' );
		const url = new URL( response.url );
		if ( ! response.ok || url.searchParams.get( 'saved' ) !== '1' ) throw new Error();
		const html = new DOMParser().parseFromString( await response.text(), 'text/html' );
		const updated = html.querySelector( '[data-role-settings]' );
		if ( ! updated ) throw new Error();
		const expanded = new Set( Array.from( form.querySelectorAll( 'details[data-group][open]' ), group => group.dataset.group ) );
		updated.querySelectorAll( 'details[data-group]' ).forEach( group => {
			group.open = expanded.has( group.dataset.group );
		} );
		updated.querySelector( '[data-template]' ).open = form.querySelector( '[data-template]' ).open;
		form.replaceWith( updated );
		showRoleChanges( updated );
		const saved = updated.querySelector( '[data-save-status]' );
		saved.textContent = saved.dataset.saved;
		updated.querySelector( '[type=submit]:not([form])' ).focus( { preventScroll: true } );
		window.scrollTo( 0, scroll );
	} catch ( error ) {
		form.inert = false;
		status.textContent = error.message === 'role-changed' ? form.dataset.conflict : form.dataset.error;
		form.querySelector( '[type=submit]:not([form])' ).focus( { preventScroll: true } );
	}
} );

const activityFilters = document.getElementById( 'itc-activity-filters' );
if ( activityFilters ) {
	const person = activityFilters.querySelector( '[name=person]' );
	const from = activityFilters.querySelector( '[name=from]' );
	const through = activityFilters.querySelector( '[name=through]' );
	const status = activityFilters.querySelector( '[role=status]' );
	const rows = document.querySelectorAll( '[data-activity-person]' );
	const update = () => {
		let count = 0;
		for ( const row of rows ) {
			const { activityPerson, minute } = row.dataset;
			row.hidden = Boolean( ( person.value && person.value !== activityPerson ) ||
				( from.value && minute < from.value ) || ( through.value && minute > through.value ) );
			if ( ! row.hidden ) count++;
		}
		const invalid = from.value && through.value && from.value > through.value;
		status.textContent = invalid ? status.dataset.range : count ? status.dataset.count.replace( '%s', count ) : status.dataset.none;
	};
	activityFilters.addEventListener( 'input', update );
	activityFilters.querySelector( 'button' ).addEventListener( 'click', () => {
		person.value = from.value = through.value = '';
		update();
	} );
	activityFilters.hidden = false;
	update();
}

function roleChangesPending( form ) {
	return Array.from( form.querySelectorAll( '[name="abilities[]"]' ) ).some( input => input.checked !== input.defaultChecked );
}

function showRoleChanges( form ) {
	const dirty = roleChangesPending( form );
	form.querySelector( '[data-role-dirty]' ).hidden = ! dirty;
	if ( dirty ) window.addEventListener( 'beforeunload', warnBeforeLeavingRole );
	else window.removeEventListener( 'beforeunload', warnBeforeLeavingRole );
	for ( const action of form.querySelectorAll( '[form="itc-mcp-share-template"]' ) ) {
		action.disabled = dirty;
	}
}

document.addEventListener( 'change', event => {
	if ( event.target.matches( '[data-role-settings] [name="abilities[]"]' ) ) showRoleChanges( event.target.form );
} );

document.addEventListener( 'click', event => {
	const discard = event.target.closest( '[data-role-discard]' );
	if ( ! discard ) return;
	const form = discard.form;
	for ( const input of form.querySelectorAll( '[name="abilities[]"]' ) ) input.checked = input.defaultChecked;
	const template = form.querySelector( '[data-template]' );
	template.querySelector( '[data-template-status]' ).textContent = '';
	template.querySelector( '[data-template-diff]' ).hidden = true;
	form.querySelector( '[data-save-status]' ).textContent = '';
	showRoleChanges( form );
	form.querySelector( '[type=submit]:not([form])' ).focus();
} );

function warnBeforeLeavingRole( event ) {
	event.preventDefault();
	event.returnValue = true;
}

function reviewRoleTemplate( panel, source ) {
	const status = panel.querySelector( '[data-template-status]' );
	const diff = panel.querySelector( '[data-template-diff]' );
	const use = panel.querySelector( '[data-template-use]' );
	diff.hidden = true;
	use.hidden = true;
	delete use.dataset.abilities;
	let policy;
	try {
		if ( source.length > 131072 ) throw new Error();
		policy = JSON.parse( source );
		if ( policy?.format !== 'itc-mcp-role' || policy.version !== 1 || typeof policy.role !== 'string' ||
			! Array.isArray( policy.abilities ) || policy.abilities.length > 2000 ||
			! policy.abilities.every( name => typeof name === 'string' && /^[a-z0-9_-]+\/[a-z0-9_-]+$/.test( name ) ) ) throw new Error();
	} catch {
		status.textContent = panel.dataset.invalid;
		return;
	}
	const form = panel.closest( 'form' );
	if ( policy.role !== form.elements.role.value ) {
		status.textContent = panel.dataset.wrongRole;
		return;
	}
	const inputs = Array.from( form.querySelectorAll( 'input[name="abilities[]"]' ) );
	const known = new Map( inputs.map( input => [ input.value, input ] ) );
	const requested = new Set( policy.abilities );
	const eligible = Array.from( requested ).filter( name => known.has( name ) );
	const missing = Array.from( requested ).filter( name => ! known.has( name ) );
	const additions = eligible.filter( name => ! known.get( name ).defaultChecked );
	const removals = inputs.filter( input => input.defaultChecked && ! requested.has( input.value ) ).map( input => input.value );
	const unavailable = requested.size > 0 && ! eligible.length;
	for ( const [ key, names ] of Object.entries( { add: additions, remove: unavailable ? [] : removals, missing } ) ) {
		const section = diff.querySelector( '[data-change="' + key + '"]' );
		const list = section.querySelector( 'ul' );
		list.replaceChildren();
		for ( const name of names ) {
			const item = document.createElement( 'li' );
			item.textContent = known.get( name )?.labels[0]?.textContent.trim() || name;
			list.append( item );
		}
		section.hidden = ! names.length;
	}
	diff.hidden = false;
	if ( unavailable ) {
		status.textContent = panel.dataset.noMatch;
		return;
	}
	status.textContent = additions.length || removals.length ? panel.dataset.ready : panel.dataset.match;
	if ( additions.length || removals.length ) {
		use.dataset.abilities = JSON.stringify( eligible );
		use.hidden = false;
	}
}

document.addEventListener( 'click', async event => {
	const button = event.target.closest( '[data-template] button[type="button"]' );
	if ( ! button ) return;
	const panel = button.closest( '[data-template]' );
	const input = panel.querySelector( '[data-template-input]' );
	const status = panel.querySelector( '[data-template-status]' );
	if ( button.hasAttribute( 'data-template-copy' ) ) {
		try {
			await navigator.clipboard.writeText( panel.dataset.savedPolicy );
			status.textContent = panel.dataset.copied;
		} catch {
			input.value = panel.dataset.savedPolicy;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			input.focus();
			input.select();
			status.textContent = panel.dataset.manual;
		}
	} else if ( button.hasAttribute( 'data-template-use' ) ) {
		const choices = new Set( JSON.parse( button.dataset.abilities ) );
		const form = panel.closest( 'form' );
		for ( const checkbox of form.querySelectorAll( 'input[name="abilities[]"]' ) ) {
			checkbox.checked = choices.has( checkbox.value );
		}
		showRoleChanges( form );
		status.textContent = panel.dataset.staged;
		button.hidden = true;
		form.querySelector( '[type="submit"]:not([form])' ).focus();
	} else {
		reviewRoleTemplate( panel, button.hasAttribute( 'data-template-network' ) ? panel.dataset.sharedPolicy : input.value );
	}
} );

document.addEventListener( 'input', event => {
	if ( ! event.target.matches( '[data-template-input]' ) ) return;
	const panel = event.target.closest( '[data-template]' );
	panel.querySelector( '[data-template-status]' ).textContent = '';
	panel.querySelector( '[data-template-diff]' ).hidden = true;
} );

function bindCopyControls( root ) {
	for ( const panel of root.querySelectorAll( '[data-mcp-copy]' ) ) {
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
}
bindCopyControls( document );

document.addEventListener( 'submit', async ( event ) => {
	const form = event.target;
	if ( ! form.matches( '[data-access-editor]' ) ) return;
	event.preventDefault();
	const screen = form.closest( '[data-user-access]' ) || form;
	if ( screen.inert ) return;
	const status = form.querySelector( '[data-save-status]' );
	const confirmation = form.querySelector( '[name="confirm_large"]' );
	if ( confirmation && ! confirmation.checked &&
		Array.from( form.querySelectorAll( '[name="abilities[]"]:checked' ) ).some( input => ! input.defaultChecked ) ) {
		status.textContent = confirmation.labels[ 0 ].textContent.trim();
		confirmation.focus();
		return;
	}
	const targets = [ form.closest( 'details.itcabmc-connection' ) || form ];
	if ( form.dataset.accessEditor === 'user' ) {
		const connections = document.getElementById( 'itcabmc-connections' );
		// Saving user access can change every connection's choices. Preserve any open draft.
		const draft = connections.querySelector( '[data-access-dirty]:not([hidden])' );
		if ( draft ) {
			status.textContent = form.dataset.connectionDraft;
			const review = form.querySelector( '[data-connection-review]' );
			review.querySelector( 'a' ).hash = draft.closest( 'details.itcabmc-connection' ).querySelector( ':scope > summary' ).id;
			review.hidden = false;
			return;
		}
		targets.push( connections );
	}
	const buttonTop = form.querySelector( '[data-access-save]' ).getBoundingClientRect().top;
	screen.inert = true;
	let savedForm = form;
	let failure = form.dataset.error;
	try {
		const response = await fetch( form.getAttribute( 'action' ), { method: 'POST', body: new FormData( form ) } );
		if ( response.status === 409 && form.dataset.conflict ) failure = form.dataset.conflict;
		if ( response.status === 422 && form.dataset.storage ) failure = form.dataset.storage;
		const url = new URL( response.url );
		if ( ! response.ok || url.searchParams.get( 'saved' ) !== '1' ) throw new Error();
		const html = new DOMParser().parseFromString( await response.text(), 'text/html' );
		const replacements = targets.map( panel => html.getElementById( panel.id ) );
		if ( ! html.getElementById( form.id ) || replacements.includes( null ) ) throw new Error();
		targets.forEach( ( panel, index ) => replaceAccessPanel( panel, replacements[ index ] ) );
		savedForm = document.getElementById( form.id );
		showAccessChanges( savedForm );
		const saved = savedForm.querySelector( '[data-save-status]' );
		saved.textContent = saved.dataset.saved;
	} catch {
		status.textContent = failure;
	} finally {
		screen.inert = false;
	}
	const button = savedForm.querySelector( '[data-access-save]' );
	const wasVisible = buttonTop >= 0 && buttonTop < window.innerHeight;
	button.focus( { preventScroll: wasVisible } );
	if ( wasVisible ) window.scrollBy( 0, button.getBoundingClientRect().top - buttonTop );
} );

function replaceAccessPanel( current, updated ) {
	if ( current instanceof HTMLDetailsElement ) updated.open = current.open;
	const expanded = new Set( Array.from( current.querySelectorAll( 'details[id][open]' ), details => details.id ) );
	for ( const details of updated.querySelectorAll( 'details[id]' ) ) details.open = expanded.has( details.id );
	current.replaceWith( updated );
	bindCopyControls( updated );
	updateGroupCounts( updated );
}

function openLinkedConnection( hash ) {
	const summary = document.getElementById( hash.slice( 1 ) );
	if ( summary?.matches( '#itcabmc-connections > details > summary' ) ) {
		summary.parentElement.open = true;
		summary.focus( { preventScroll: true } );
	}
}
window.addEventListener( 'pageshow', () => openLinkedConnection( window.location.hash ) );
window.addEventListener( 'hashchange', () => openLinkedConnection( window.location.hash ) );
document.addEventListener( 'click', event => {
	const link = event.target.closest( '[data-connection-review] a' );
	if ( link ) openLinkedConnection( link.hash );
} );

const activityFilters = document.getElementById( 'itcabmc-activity-filters' );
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
			row.hidden = Boolean( ( person.value && person.value !== activityPerson && person.value !== row.dataset.activityActor ) ||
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

function accessChangesPending( form ) {
	const source = form.querySelector( 'input[type=radio]:checked' );
	if ( source && ! source.defaultChecked ) return true;
	if ( source && [ 'inherit', 'user-policy' ].includes( source.value ) ) return false;
	return Array.from( form.querySelectorAll( '[name="abilities[]"], [name="adapter_pass[]"]' ) ).some( input => input.checked !== input.defaultChecked );
}

function showAccessChanges( form ) {
	const dirty = accessChangesPending( form );
	form.querySelector( '[data-access-dirty]' ).hidden = ! dirty;
	form.querySelector( '[data-save-status]' ).textContent = '';
	const review = document.querySelector( '[data-connection-review]:not([hidden])' );
	if ( review && ! document.querySelector( '#itcabmc-connections [data-access-dirty]:not([hidden])' ) ) {
		review.hidden = true;
		review.closest( 'form' ).querySelector( '[data-save-status]' ).textContent = '';
	}
	updateGroupCounts( form );
	if ( document.querySelector( '[data-access-dirty]:not([hidden])' ) ) window.addEventListener( 'beforeunload', warnBeforeLeavingAccess );
	else window.removeEventListener( 'beforeunload', warnBeforeLeavingAccess );
	for ( const action of form.querySelectorAll( '[form="itcabmc-share-template"]' ) ) {
		action.disabled = dirty;
	}
}

function updateGroupCounts( root ) {
	const lang = document.documentElement.lang || undefined;
	for ( const counter of root.querySelectorAll( '[data-count-format]' ) ) {
		const group = counter.closest( '[data-group]' );
		const selected = group.querySelectorAll( '.itcabmc-ability-row > label > input:checked' ).length;
		const total = group.querySelectorAll( '.itcabmc-ability-row > label > input' ).length;
		const count = group.dataset.countMode === 'blocked' ? total - selected : selected;
		counter.textContent = counter.dataset.countFormat.replace( '%1$s', count.toLocaleString( lang ) ).replace( '%2$s', total.toLocaleString( lang ) );
	}
}
updateGroupCounts( document );

document.addEventListener( 'change', event => {
	if ( event.target.matches( '[data-access-editor] [name="adapter_pass[]"], [data-access-editor] input[type=radio], [data-access-editor] [name="abilities[]"]' ) ) showAccessChanges( event.target.form );
} );

document.addEventListener( 'click', event => {
	const discard = event.target.closest( '[data-access-discard]' );
	if ( ! discard ) return;
	const form = discard.form;
	for ( const input of form.querySelectorAll( 'input[type=checkbox], input[type=radio]' ) ) input.checked = input.defaultChecked;
	const template = form.querySelector( '[data-template]' );
	if ( template ) {
		template.querySelector( '[data-template-status]' ).textContent = '';
		template.querySelector( '[data-template-diff]' ).hidden = true;
	}
	showAccessChanges( form );
	form.querySelector( '[data-access-save]' ).focus();
} );

function warnBeforeLeavingAccess( event ) {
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
		showAccessChanges( form );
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

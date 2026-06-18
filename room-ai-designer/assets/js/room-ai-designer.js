( function () {
	'use strict';

	function bytesToMegabytes( bytes ) {
		return Math.round( bytes / 1024 / 1024 );
	}

	function getConfig() {
		return window.RoomAIDesigner || {
			restUrl: '',
			nonce: '',
			maxUploadSize: 0,
			strings: {},
		};
	}

	function showStatus( wrapper, message, type ) {
		var status = wrapper.querySelector( '.room-ai-designer__status' );
		if ( ! status ) {
			return;
		}

		status.hidden = false;
		status.textContent = message;
		status.className = 'room-ai-designer__status room-ai-designer__status--' + type;
	}

	function hideStatus( wrapper ) {
		var status = wrapper.querySelector( '.room-ai-designer__status' );
		if ( status ) {
			status.hidden = true;
			status.textContent = '';
		}
	}

	function clearResult( wrapper ) {
		var result = wrapper.querySelector( '.room-ai-designer__result' );
		if ( result ) {
			result.hidden = true;
			result.innerHTML = '';
		}
	}

	function renderResult( wrapper, payload ) {
		var result = wrapper.querySelector( '.room-ai-designer__result' );
		if ( ! result ) {
			return;
		}

		var imageUrl = payload.image_url || ( payload.generated_image && payload.generated_image.url );
		if ( ! imageUrl ) {
			return;
		}

		var revisedPrompt = payload.revised_prompt
			? '<p class="room-ai-designer__revised-prompt"><strong>AI revised prompt:</strong> ' + escapeHtml( payload.revised_prompt ) + '</p>'
			: '';

		result.innerHTML =
			'<h3>Generated design</h3>' +
			'<a href="' + encodeURI( imageUrl ) + '" target="_blank" rel="noopener">' +
			'<img src="' + encodeURI( imageUrl ) + '" alt="Generated room design">' +
			'</a>' +
			revisedPrompt +
			'<p><a href="' + encodeURI( imageUrl ) + '" target="_blank" rel="noopener">Open full-size image</a></p>';
		result.hidden = false;
	}

	function escapeHtml( value ) {
		return String( value )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	function getErrorMessage( payload, fallback ) {
		if ( payload && payload.message ) {
			return payload.message;
		}

		return fallback;
	}

	function selectedFilesAreValid( form, config ) {
		if ( ! config.maxUploadSize ) {
			return true;
		}

		var inputs = form.querySelectorAll( 'input[type="file"]' );
		for ( var i = 0; i < inputs.length; i++ ) {
			for ( var j = 0; j < inputs[ i ].files.length; j++ ) {
				if ( inputs[ i ].files[ j ].size > config.maxUploadSize ) {
					return false;
				}
			}
		}

		return true;
	}

	function validateForm( form, wrapper, config ) {
		var strings = config.strings || {};
		var roomInput = form.querySelector( 'input[name="room_image"]' );
		var referenceInput = form.querySelector( 'input[name="reference_images[]"]' );
		var promptInput = form.querySelector( 'textarea[name="prompt"]' );

		if ( ! roomInput || ! roomInput.files || ! roomInput.files.length ) {
			showStatus( wrapper, strings.missingImage || 'Please upload a room image first.', 'error' );
			return false;
		}

		if ( ! promptInput || ! promptInput.value.trim() ) {
			showStatus( wrapper, strings.missingPrompt || 'Please describe the design change you want.', 'error' );
			return false;
		}

		if ( referenceInput && config.maxReferences && referenceInput.files.length > config.maxReferences ) {
			showStatus(
				wrapper,
				( strings.tooManyRefs || 'Please remove extra reference images before generating.' ) + ' Max: ' + config.maxReferences + '.',
				'error'
			);
			return false;
		}

		if ( ! selectedFilesAreValid( form, config ) ) {
			var maxSize = bytesToMegabytes( config.maxUploadSize );
			showStatus(
				wrapper,
				( strings.fileTooLarge || 'One or more selected images exceed the site upload limit.' ) + ' Max: ' + maxSize + ' MB.',
				'error'
			);
			return false;
		}

		return true;
	}

	function handleSubmit( event ) {
		event.preventDefault();

		var form = event.currentTarget;
		var wrapper = form.closest( '[data-room-ai-designer]' );
		var config = getConfig();
		var strings = config.strings || {};
		var button = form.querySelector( 'button[type="submit"]' );

		if ( ! wrapper || ! validateForm( form, wrapper, config ) ) {
			return;
		}

		clearResult( wrapper );
		showStatus( wrapper, strings.generating || 'Generating your design...', 'loading' );

		if ( button ) {
			button.disabled = true;
			button.dataset.originalText = button.textContent;
			button.textContent = strings.generating || 'Generating...';
		}

		fetch( config.restUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: config.nonce ? { 'X-WP-Nonce': config.nonce } : {},
			body: new FormData( form ),
		} )
			.then( function ( response ) {
				return response.json().catch( function () {
					return {};
				} ).then( function ( payload ) {
					if ( ! response.ok ) {
						throw payload;
					}

					return payload;
				} );
			} )
			.then( function ( payload ) {
				hideStatus( wrapper );
				renderResult( wrapper, payload );
			} )
			.catch( function ( errorPayload ) {
				showStatus( wrapper, getErrorMessage( errorPayload, strings.genericError || 'Unable to generate the image. Please try again.' ), 'error' );
			} )
			.finally( function () {
				if ( button ) {
					button.disabled = false;
					button.textContent = button.dataset.originalText || 'Generate design';
				}
			} );
	}

	function init() {
		var widgets = document.querySelectorAll( '[data-room-ai-designer]' );
		for ( var i = 0; i < widgets.length; i++ ) {
			var form = widgets[ i ].querySelector( '.room-ai-designer__form' );
			if ( form ) {
				form.addEventListener( 'submit', handleSubmit );
			}
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );

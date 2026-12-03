import { __ } from '@wordpress/i18n';
import Icon from './Icon';

/**
 * "Need a hand?" card with the developer's or agency's contact details.
 *
 * @param {Object} props      Props.
 * @param {Object} props.help { title, text, email, phone, url }.
 * @return {Element} Card.
 */
export default function HelpCard( { help } ) {
	const website = help.url ? help.url.replace( /^https?:\/\//, '' ).replace( /\/$/, '' ) : '';

	return (
		<section className="sd-card sd-help" aria-labelledby="sd-help-title">
			<h3 id="sd-help-title" className="sd-card__title">
				<Icon name="users" />
				{ help.title }
			</h3>
			{ help.text && <p>{ help.text }</p> }
			<ul className="sd-help__links" role="list">
				{ help.email && (
					<li>
						<a className="sd-link" href={ `mailto:${ help.email }` }>
							<Icon name="mail" size={ 16 } />
							{ help.email }
						</a>
					</li>
				) }
				{ help.phone && (
					<li>
						<a className="sd-link" href={ `tel:${ help.phone.replace( /[^\d+]/g, '' ) }` }>
							<Icon name="phone" size={ 16 } />
							{ help.phone }
						</a>
					</li>
				) }
				{ help.url && (
					<li>
						<a className="sd-link" href={ help.url } target="_blank" rel="noreferrer">
							<Icon name="external" size={ 16 } />
							{ website }
							<span className="screen-reader-text">{ __( '(opens in a new tab)', 'shopdesk' ) }</span>
						</a>
					</li>
				) }
			</ul>
		</section>
	);
}

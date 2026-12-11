<?php
/**
 * RoyalNet Form Studio フィールド定義・HTML描画エンジンクラス
 *
 * 無料版標準フィールドの定義と、フロントエンド用セキュアHTMLの生成を担当する。
 * Pro版からは rnfs_field_types / rnfs_render_field_html フィルターで拡張可能。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RNFS_Fields {

	/**
	 * 利用可能なフィールドタイプ一覧を取得
	 *
	 * @return array
	 */
	public static function get_field_types(): array {
		$types = array(
			'text'     => array(
				'label' => __( 'Single Line Text', 'royalnet-form-studio' ),
				'icon'  => 'T',
				'pro'   => false,
			),
			'email'    => array(
				'label' => __( 'Email', 'royalnet-form-studio' ),
				'icon'  => '@',
				'pro'   => false,
			),
			'tel'      => array(
				'label' => __( 'Phone', 'royalnet-form-studio' ),
				'icon'  => '☎',
				'pro'   => false,
			),
			'url'      => array(
				'label' => __( 'URL', 'royalnet-form-studio' ),
				'icon'  => '🔗',
				'pro'   => false,
			),
			'date'     => array(
				'label' => __( 'Date', 'royalnet-form-studio' ),
				'icon'  => '📅',
				'pro'   => false,
			),
			'textarea' => array(
				'label' => __( 'Paragraph Text', 'royalnet-form-studio' ),
				'icon'  => '¶',
				'pro'   => false,
			),
			'select'   => array(
				'label' => __( 'Dropdown', 'royalnet-form-studio' ),
				'icon'  => '▾',
				'pro'   => false,
			),
			'radio'    => array(
				'label' => __( 'Radio Buttons', 'royalnet-form-studio' ),
				'icon'  => '◉',
				'pro'   => false,
			),
			'checkbox' => array(
				'label' => __( 'Checkboxes', 'royalnet-form-studio' ),
				'icon'  => '☑',
				'pro'   => false,
			),
			'consent'  => array(
				'label' => __( 'Consent Checkbox', 'royalnet-form-studio' ),
				'icon'  => '✓',
				'pro'   => false,
			),
		);

		/**
		 * フィールドタイプ定義を拡張するためのフィルター（Pro版で使用）
		 *
		 * @param array $types フィールドタイプ配列
		 */
		return apply_filters( 'rnfs_field_types', $types );
	}

	/**
	 * 単一フィールドのHTMLを描画
	 *
	 * @param array $field   フィールド設定配列
	 * @param int   $form_id フォームID
	 * @return string
	 */
	public static function render_field( array $field, int $form_id ): string {
		$type        = sanitize_key( $field['type'] ?? 'text' );
		$id          = sanitize_html_class( $field['id'] ?? uniqid( 'fld_' ) );
		$name        = sanitize_key( $field['name'] ?? $id );
		$label       = $field['label'] ?? '';
		$placeholder = $field['placeholder'] ?? '';
		$required    = ! empty( $field['required'] );
		$width       = ( isset( $field['width'] ) && 'half' === $field['width'] ) ? 'half' : 'full';
		$options     = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();

		$custom_id     = sanitize_html_class( (string) ( $field['css_id'] ?? '' ) );
		$custom_class  = RNFS_Shortcode::sanitize_html_classes( (string) ( $field['css_class'] ?? '' ) );
		$help_text     = trim( (string) ( $field['help_text'] ?? '' ) );
		$confirm_email = ( 'email' === $type ) && ! empty( $field['confirm_email'] );
		$min_length      = absint( $field['min_length'] ?? 0 );
		$max_length      = absint( $field['max_length'] ?? 0 );
		$pattern         = trim( (string) ( $field['pattern'] ?? '' ) );
		$validate_format = array_key_exists( 'validate_format', $field ) ? ! empty( $field['validate_format'] ) : true;
		$min_date        = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $field['min_date'] ?? '' ) ) ? (string) $field['min_date'] : '';
		$max_date        = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $field['max_date'] ?? '' ) ) ? (string) $field['max_date'] : '';

		$input_id   = '' !== $custom_id ? $custom_id : ( 'rnf-' . $form_id . '-' . $id );
		$input_name = 'fields[' . $name . ']';
		$req_attr   = $required ? ' required aria-required="true"' : '';
		$help_id    = $input_id . '_help';
		$desc_attr  = '' !== $help_text ? ' aria-describedby="' . esc_attr( $help_id ) . '"' : '';
		$val_attrs  = '';
		if ( $min_length > 0 ) {
			$val_attrs .= ' minlength="' . esc_attr( (string) $min_length ) . '"';
		}
		if ( $max_length > 0 ) {
			$val_attrs .= ' maxlength="' . esc_attr( (string) $max_length ) . '"';
		}
		if ( '' !== $pattern ) {
			$val_attrs .= ' data-rn-pattern="' . esc_attr( $pattern ) . '"';
		}
		if ( ! $validate_format ) {
			$val_attrs .= ' data-rn-no-format-check="1"';
		}
		if ( 'date' === $type ) {
			if ( '' !== $min_date ) {
				$val_attrs .= ' min="' . esc_attr( $min_date ) . '"';
			}
			if ( '' !== $max_date ) {
				$val_attrs .= ' max="' . esc_attr( $max_date ) . '"';
			}
		}

		// 条件分岐等のカスタム属性（Pro版が利用）
		$wrapper_attrs = '';
		if ( ! empty( $field['conditions'] ) && is_array( $field['conditions'] ) ) {
			$wrapper_attrs .= ' data-rn-conditions="' . esc_attr( wp_json_encode( $field['conditions'] ) ) . '"';
		}

		$width_class = ( 'half' === $width ) ? 'rn-form-col-half' : 'rn-form-col-full';
		$field_cls   = trim( 'rn-form-field ' . $width_class . ( '' !== $custom_class ? ' ' . $custom_class : '' ) );

		$badge_html = $required
			? '<span class="rn-required">' . esc_html__( 'Required', 'royalnet-form-studio' ) . '</span>'
			: '<span class="rn-optional">' . esc_html__( 'Optional', 'royalnet-form-studio' ) . '</span>';

		$html = '<div class="' . esc_attr( $field_cls ) . '" data-field-name="' . esc_attr( $name ) . '" data-field-type="' . esc_attr( $type ) . '"' . $wrapper_attrs . '>';

		// Pro版等のカスタムフィールド描画フック
		$custom_html = apply_filters( 'rnfs_render_field_html', '', $field, $form_id, $input_id, $input_name );
		if ( '' !== $custom_html ) {
			$html .= $custom_html;
			$html .= '</div>';
			return $html;
		}

		switch ( $type ) {
			case 'textarea':
				$html .= '<label for="' . esc_attr( $input_id ) . '" class="rn-form-label">' . esc_html( $label ) . ' ' . $badge_html . '</label>';
				$html .= '<textarea id="' . esc_attr( $input_id ) . '" name="' . esc_attr( $input_name ) . '" rows="5" class="rn-input rn-textarea" placeholder="' . esc_attr( $placeholder ) . '"' . $req_attr . $desc_attr . $val_attrs . '></textarea>';
				break;

			case 'select':
				$html .= '<label for="' . esc_attr( $input_id ) . '" class="rn-form-label">' . esc_html( $label ) . ' ' . $badge_html . '</label>';
				$html .= '<select id="' . esc_attr( $input_id ) . '" name="' . esc_attr( $input_name ) . '" class="rn-input rn-select"' . $req_attr . '>';
				$default_opt = $placeholder ? $placeholder : __( 'Please select', 'royalnet-form-studio' );
				$html .= '<option value="">' . esc_html( $default_opt ) . '</option>';
				foreach ( $options as $opt ) {
					$html .= '<option value="' . esc_attr( $opt ) . '">' . esc_html( $opt ) . '</option>';
				}
				$html .= '</select>';
				break;

			case 'radio':
				$html .= '<span class="rn-form-label">' . esc_html( $label ) . ' ' . $badge_html . '</span>';
				$html .= '<div class="rn-choice-group">';
				foreach ( $options as $idx => $opt ) {
					$opt_id = $input_id . '_' . $idx;
					$html .= '<label class="rn-choice-label" for="' . esc_attr( $opt_id ) . '">';
					$html .= '<input type="radio" id="' . esc_attr( $opt_id ) . '" name="' . esc_attr( $input_name ) . '" value="' . esc_attr( $opt ) . '"' . ( 0 === $idx ? $req_attr : '' ) . ' />';
					$html .= '<span>' . esc_html( $opt ) . '</span>';
					$html .= '</label>';
				}
				$html .= '</div>';
				break;

			case 'checkbox':
				$html .= '<span class="rn-form-label">' . esc_html( $label ) . ' ' . $badge_html . '</span>';
				$html .= '<div class="rn-choice-group">';
				foreach ( $options as $idx => $opt ) {
					$opt_id = $input_id . '_' . $idx;
					$html .= '<label class="rn-choice-label" for="' . esc_attr( $opt_id ) . '">';
					$html .= '<input type="checkbox" id="' . esc_attr( $opt_id ) . '" name="' . esc_attr( $input_name ) . '[]" value="' . esc_attr( $opt ) . '" />';
					$html .= '<span>' . esc_html( $opt ) . '</span>';
					$html .= '</label>';
				}
				$html .= '</div>';
				break;

			case 'consent':
				$policy_url = $placeholder ? esc_url( $placeholder ) : esc_url( home_url( '/privacy-policy/' ) );
				$html .= '<div class="rn-consent-field">';
				$html .= '<label class="rn-checkbox-label" for="' . esc_attr( $input_id ) . '">';
				$html .= '<input type="checkbox" id="' . esc_attr( $input_id ) . '" name="' . esc_attr( $input_name ) . '" value="1"' . $req_attr . ' />';
				$html .= '<span><a href="' . $policy_url . '" target="_blank" rel="noopener noreferrer" class="rn-policy-link">' . esc_html( $label ) . '</a> ' . $badge_html . '</span>';
				$html .= '</label>';
				$html .= '</div>';
				break;

			case 'email':
			case 'tel':
			case 'url':
			case 'date':
			case 'text':
			default:
				$input_type = in_array( $type, array( 'email', 'tel', 'url', 'date', 'text' ), true ) ? $type : 'text';
				if ( $confirm_email ) {
					$confirm_layout = ( isset( $field['confirm_email_layout'] ) && 'horizontal' === $field['confirm_email_layout'] ) ? 'horizontal' : 'vertical';
					$confirm_id     = $input_id . '_confirm';
					$confirm_name   = 'fields[' . $name . '_confirm]';
					/* translators: %s: Email field label */
					$confirm_lbl    = sprintf( __( 'Confirm %s', 'royalnet-form-studio' ), $label );
					$html .= '<div class="rn-email-pair rn-email-pair-' . esc_attr( $confirm_layout ) . '">';
					$html .= '<div class="rn-email-pair-item">';
					$html .= '<label for="' . esc_attr( $input_id ) . '" class="rn-form-label">' . esc_html( $label ) . ' ' . $badge_html . '</label>';
					$html .= '<input type="email" id="' . esc_attr( $input_id ) . '" name="' . esc_attr( $input_name ) . '" class="rn-input" placeholder="' . esc_attr( $placeholder ) . '"' . $req_attr . $desc_attr . $val_attrs . ' />';
					$html .= '</div>';
					$html .= '<div class="rn-email-pair-item rn-email-confirm-wrap">';
					$html .= '<label for="' . esc_attr( $confirm_id ) . '" class="rn-form-label rn-confirm-email-label">' . esc_html( $confirm_lbl ) . ' ' . $badge_html . '</label>';
					$html .= '<input type="email" id="' . esc_attr( $confirm_id ) . '" name="' . esc_attr( $confirm_name ) . '" class="rn-input rn-confirm-email-input" data-rn-confirm-for="' . esc_attr( $name ) . '" placeholder="' . esc_attr__( 'Re-enter your email address', 'royalnet-form-studio' ) . '" autocomplete="email"' . $req_attr . ' />';
					$html .= '</div>';
					$html .= '</div>';
				} else {
					$html .= '<label for="' . esc_attr( $input_id ) . '" class="rn-form-label">' . esc_html( $label ) . ' ' . $badge_html . '</label>';
					$html .= '<input type="' . esc_attr( $input_type ) . '" id="' . esc_attr( $input_id ) . '" name="' . esc_attr( $input_name ) . '" class="rn-input" placeholder="' . esc_attr( $placeholder ) . '"' . $req_attr . $desc_attr . $val_attrs . ' />';
				}
				break;
		}

		if ( '' !== $help_text ) {
			$html .= '<p id="' . esc_attr( $help_id ) . '" class="rn-field-help">' . esc_html( $help_text ) . '</p>';
		}

		$html .= '</div>';
		return $html;
	}
}

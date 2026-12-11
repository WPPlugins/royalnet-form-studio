/**
 * RoyalNet Form Studio Gutenbergブロック定義 (Vanilla JS / wp.element)
 */
(function (blocks, element, blockEditor, components) {
    'use strict';

    const el = element.createElement;
    const useBlockProps = blockEditor.useBlockProps;
    const SelectControl = components.SelectControl;

    blocks.registerBlockType('royalnet-form-studio/form', {
        title: 'RoyalNet Form Studio',
        icon: 'feedback',
        category: 'widgets',
        attributes: {
            formId: {
                type: 'number',
                default: 0
            }
        },
        edit: function (props) {
            const blockProps = useBlockProps({
                style: {
                    padding: '20px',
                    border: '1px dashed #94a3b8',
                    borderRadius: '10px',
                    background: 'rgba(248, 250, 252, 0.9)'
                }
            });
            const options = (window.rnfsBlockData && window.rnfsBlockData.forms) || [];
            const i18n = (window.rnfsBlockData && window.rnfsBlockData.i18n) || {};

            return el(
                'div',
                blockProps,
                el('strong', { style: { display: 'block', marginBottom: '8px' } }, i18n.blockTitle || 'RoyalNet Form Studio Embed'),
                el(SelectControl, {
                    label: i18n.selectLabel || 'Select a form to display',
                    value: props.attributes.formId,
                    options: options,
                    onChange: function (val) {
                        props.setAttributes({ formId: parseInt(val, 10) || 0 });
                    }
                })
            );
        },
        save: function () {
            return null; // Dynamic block
        }
    });
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components);

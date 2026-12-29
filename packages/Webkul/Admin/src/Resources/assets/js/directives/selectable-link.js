/**
 * Link whose text can be selected and copied (tel:/mailto: in the contact card, ticket #793).
 *
 * After dragging or double-clicking over the link text the browser still fires a click on
 * mouseup and would open the dialer or mail client. When text inside the link is selected the
 * click only keeps the selection; a plain single click (no selection) still follows the link.
 */
const followUnlessTextSelected = (event) => {
    const selection = window.getSelection();

    if (
        selection
        && ! selection.isCollapsed
        && selection.toString().trim() !== ''
        && selection.containsNode(event.currentTarget, true)
    ) {
        event.preventDefault();
    }
};

export default {
    mounted(el) {
        el.addEventListener('click', followUnlessTextSelected);
    },

    unmounted(el) {
        el.removeEventListener('click', followUnlessTextSelected);
    },
};

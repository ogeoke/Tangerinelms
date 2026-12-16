// Reset buttons next to a shared search field (Form::getSearchBox with 'reset' => true).
// Clears the field, tells listeners it changed, then clicks the field's icon button so the page runs its own search.
document.addEventListener('click', function (event) {
    var reset = event.target.closest ? event.target.closest('[data-search-reset]') : null;
    if (!reset) {
        return;
    }
    event.preventDefault();

    var input = document.getElementById(reset.getAttribute('data-search-reset'));
    var search = document.getElementById(reset.getAttribute('data-search-button'));
    if (input) {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (search) {
        search.click();
    }
});

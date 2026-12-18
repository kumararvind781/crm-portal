</div>
<script src="<?= BASE_URL ?>assets/js/app.js"></script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/jquery/dist/jquery.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>


<script>
    document.addEventListener('DOMContentLoaded', function () {
        const systemSelect = document.getElementById('system_select');
        const systemsInput = document.getElementById('systems_used');
        const selectedBox = document.getElementById('selectedSystems');
        const otherDiv = document.getElementById('otherDiv');
        const otherInput = document.getElementById('otherSystem');

        if (!systemSelect || !systemsInput || !selectedBox) {
            return;
        }

        let selectedSystems = systemsInput.value
            .split(',')
            .map(function (item) {
                return item.trim();
            })
            .filter(function (item) {
                return item !== '';
            });

        selectedSystems = [...new Set(selectedSystems)];

        function updateHiddenInput() {
            systemsInput.value = selectedSystems.join(',');
        }

        function renderSelectedSystems() {
            selectedBox.innerHTML = '';

            selectedSystems.forEach(function (systemName) {
                const tag = document.createElement('span');

                tag.style.cssText = `
                display: inline-flex;
                align-items: center;
                gap: 7px;
                margin: 4px;
                padding: 7px 12px;
                border-radius: 18px;
                background: #1677ff;
                color: #ffffff;
                font-size: 14px;
            `;

                const text = document.createElement('span');
                text.textContent = systemName;

                const removeButton = document.createElement('button');
                removeButton.type = 'button';
                removeButton.textContent = '×';

                removeButton.style.cssText = `
                border: 0;
                padding: 0;
                background: transparent;
                color: #ffffff;
                cursor: pointer;
                font-size: 18px;
                line-height: 1;
            `;

                removeButton.addEventListener('click', function () {
                    selectedSystems = selectedSystems.filter(function (item) {
                        return item !== systemName;
                    });

                    updateHiddenInput();
                    renderSelectedSystems();
                });

                tag.appendChild(text);
                tag.appendChild(removeButton);
                selectedBox.appendChild(tag);
            });
        }

        systemSelect.addEventListener('change', function () {
            const selectedValue = systemSelect.value;

            if (selectedValue === '') {
                return;
            }

            if (selectedValue === '__other__') {
                otherDiv.style.display = 'block';
                otherInput.focus();
                systemSelect.value = '';
                return;
            }

            if (!selectedSystems.includes(selectedValue)) {
                selectedSystems.push(selectedValue);
            }

            updateHiddenInput();
            renderSelectedSystems();

            // Reset dropdown after adding.
            systemSelect.selectedIndex = 0;
        });

        function addOtherSystem() {
            const otherValue = otherInput.value.trim();

            if (otherValue !== '' && !selectedSystems.includes(otherValue)) {
                selectedSystems.push(otherValue);
            }

            otherInput.value = '';
            otherDiv.style.display = 'none';

            updateHiddenInput();
            renderSelectedSystems();
            systemSelect.selectedIndex = 0;
        }

        otherInput.addEventListener('change', addOtherSystem);

        otherInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                addOtherSystem();
            }
        });

        updateHiddenInput();
        renderSelectedSystems();
    });
</script>

<style>
    /* Disable text selection across CRM */
    body {
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
        user-select: none;
    }

    /* Keep form fields editable and selectable */
    input,
    textarea,
    select,
    [contenteditable="true"],
    .allow-copy {
        -webkit-user-select: text;
        -moz-user-select: text;
        -ms-user-select: text;
        user-select: text;
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function () {

        function isEditable(element) {
            return element.closest(
                'input, textarea, select, [contenteditable="true"], .allow-copy'
            );
        }

        // Block Ctrl+C, Ctrl+X and Ctrl+V outside form fields
        document.addEventListener('keydown', function (event) {
            if ((event.ctrlKey || event.metaKey) &&
                ['c', 'x', 'v'].includes(event.key.toLowerCase()) &&
                !isEditable(event.target)) {
                event.preventDefault();
            }
        });

        // Block right-click outside form fields
        document.addEventListener('contextmenu', function (event) {
            if (!isEditable(event.target)) {
                event.preventDefault();
            }
        });

        // Block copy and cut outside form fields
        document.addEventListener('copy', function (event) {
            if (!isEditable(event.target)) {
                event.preventDefault();
            }
        });

        document.addEventListener('cut', function (event) {
            if (!isEditable(event.target)) {
                event.preventDefault();
            }
        });

        // Block drag-to-copy
        document.addEventListener('dragstart', function (event) {
            if (!isEditable(event.target)) {
                event.preventDefault();
            }
        });

    });
</script>

<!-- Global international telephone inputs for all CRM forms -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@25.3.1/build/css/intlTelInput.css">
<script src="https://cdn.jsdelivr.net/npm/intl-tel-input@25.3.1/build/js/intlTelInput.min.js"></script>
<style>
    .iti { width: 100%; }
    .iti input { width: 100%; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.intlTelInput) return;

    const aliases = {
        'india': 'in', 'uae': 'ae', 'united arab emirates': 'ae',
        'usa': 'us', 'united states': 'us', 'united states of america': 'us',
        'uk': 'gb', 'united kingdom': 'gb', 'england': 'gb',
        'saudi arabia': 'sa', 'qatar': 'qa', 'kuwait': 'kw',
        'singapore': 'sg', 'australia': 'au', 'canada': 'ca'
    };

    function countryIso(value) {
        const name = (value || '').trim().toLowerCase();
        if (!name) return '';
        if (aliases[name]) return aliases[name];
        const found = window.intlTelInput.getCountryData().find(c => c.name.toLowerCase() === name);
        return found ? found.iso2 : '';
    }

    document.querySelectorAll('input.crm-phone').forEach(function (input) {
        if (input.dataset.itiReady === '1') return;
        input.dataset.itiReady = '1';

        const form = input.closest('form');
        const sourceName = input.dataset.countrySource || 'person_country';
        const countryInput = form ? form.querySelector('[name="' + sourceName + '"]') : null;
        const savedValue = (input.value || '').trim();
        const initialIso = countryIso(countryInput ? countryInput.value : '') || 'in';

        const iti = window.intlTelInput(input, {
            initialCountry: initialIso,
            separateDialCode: true,
            nationalMode: true,
            autoPlaceholder: 'polite',
            utilsScript: 'https://cdn.jsdelivr.net/npm/intl-tel-input@25.3.1/build/js/utils.js'
        });

        // Existing international numbers keep their original country code.
        if (savedValue) {
            iti.setNumber(savedValue);
        }

        // Person/Company Country sets the default dial code for blank fields.
        if (countryInput) {
            countryInput.addEventListener('change', function () {
                if (!(input.value || '').trim()) {
                    const iso = countryIso(countryInput.value);
                    if (iso) iti.setCountry(iso);
                }
            });
        }

        if (form) {
            form.addEventListener('submit', function () {
                const entered = (input.value || '').trim();
                if (!entered) {
                    input.value = '';
                    return;
                }
                let number = '';
                try { number = iti.getNumber(); } catch (e) {}
                if (!number || number.charAt(0) !== '+') {
                    const selected = iti.getSelectedCountryData() || {};
                    const dial = String(selected.dialCode || '');
                    let digits = entered.replace(/\D/g, '');
                    if (dial && digits.indexOf(dial) === 0 && digits.length > dial.length + 5) {
                        digits = digits.substring(dial.length);
                    }
                    number = dial ? '+' + dial + digits : digits;
                }
                input.value = number;
            });
        }
    });
});
</script>

</body>

</html>
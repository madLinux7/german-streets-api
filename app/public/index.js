// Translation object with all strings
const translations = {
    en: {
        toc_title: "Table of Contents",
        endpoint_description: "Search German streets, cities, and postal codes using two different methods:",
        single_method: "Single Query Method",
        chaining_method: "Chaining Method",
        single_method_desc: "Filter by one field at a time using simple parameters.",
        chaining_method_desc: "Filter by multiple fields with AND/OR logic using JSON filters.",

        // Parameters
        field_param: "field (optional, default: \"street_name\")",
        operator_param: "operator (optional, default: \"contains\")",
        value_param: "value (required)",
        limit_param: "limit (optional, default: 100, max: 1000)",
        fields_param: "fields (optional)",
        offset_param: "offset (optional, default: 0)",
        filters_param: "filters (required for chaining method)",
        logic_param: "logic (optional, default: \"AND\")",

        // Field descriptions
        street_name_desc: "Search in street names",
        city_name_desc: "Search in city names",
        zip_code_desc: "Search in postal codes",
        regional_key_desc: "Search in regional keys",
        borough_name_desc: "Search in borough names",

        // Operator descriptions
        contains_desc: "Field contains the value",
        contains_not_desc: "Field does not contain the value",
        equals_desc: "Field equals the value exactly",
        equals_not_desc: "Field does not equal the value",
        starts_with_desc: "Field starts with the value",
        ends_with_desc: "Field ends with the value",

        // Other descriptions
        value_desc: "The search value (max 255 characters)",
        limit_desc: "Number of results to return",
        fields_desc: "Comma-separated list of fields to return",
        offset_desc: "Number of results to skip (for pagination)",
        filters_desc: "JSON array of filter objects. Each filter must have:",
        logic_desc: "How to combine multiple filter conditions",

        // Logic options
        and_logic: "All conditions must match (default)",
        or_logic: "Any condition can match",

        // Examples
        example: "Example:",
        response: "Response:",
        simple_example: "Simple Example (single filter in JSON):",
        multiple_and_example: "Multiple filters with AND logic:",
        multiple_or_example: "Multiple filters with OR logic:",
        complex_example: "Complex example - streets in specific zip codes OR containing \"Haupt\":",

        // Sections
        available_fields_operators: "Available Fields and Operators",
        both_methods_desc: "Both methods use the same fields and operators:",
        available_fields: "Available Fields:",
        available_operators: "Available Operators:",
        error_responses: "Error Responses",

        // Error examples
        missing_value: "Missing value:",
        invalid_field: "Invalid field:",
        rate_limit: "Rate limit exceeded:",
        invalid_json: "Invalid JSON in filters:",
        invalid_logic: "Invalid logic parameter:",
        empty_value: "Empty value in filter:",

        // Footer
        impress: "Impress",
        data_privacy: "Data Privacy",
        provided_with_love: "Provided with ♥ by",

        // Programming Examples
        programming_examples: "Programming Language Examples",
        programming_examples_desc: "Complete code examples for using the German Streets API with different (scripting-)languages:",
        javascript_example: "JavaScript (Node.js)",
        javascript_desc: "Using axios for HTTP requests:",
        python_example: "Python",
        python_desc: "Using the requests library:",
        php_example: "PHP",
        php_desc: "Using file_get_contents (or curl for more advanced usage):",
        curl_example: "cURL",
        curl_desc: "Command line examples for testing:",
        basic_curl: "Basic search:",
        advanced_curl: "Multi-filter search:"
    },
    de: {
        toc_title: "Inhaltsverzeichnis",
        endpoint_description: "Durchsuche deutsche Straßen, Städte und Postleitzahlen - es stehen zwei verschiedene Methoden zur Auswahl:",
        single_method: "Einzelabfrage-Methode",
        chaining_method: "Verkettungs-Methode",
        single_method_desc: "Filter nach einem Feld gleichzeitig mit einfachen Parametern.",
        chaining_method_desc: "Filter nach mehreren Feldern mit UND/ODER-Logik mittels JSON-Filtern.",

        // Parameters
        field_param: "field (optional, Standard: \"street_name\")",
        operator_param: "operator (optional, Standard: \"contains\")",
        value_param: "value (erforderlich)",
        limit_param: "limit (optional, Standard: 100, max: 1000)",
        fields_param: "fields (optional)",
        offset_param: "offset (optional, Standard: 0)",
        filters_param: "filters (erforderlich für Verkettungs-Methode)",
        logic_param: "logic (optional, Standard: \"AND\")",

        // Field descriptions
        street_name_desc: "Suche in Straßennamen",
        city_name_desc: "Suche in Stadtnamen",
        zip_code_desc: "Suche in Postleitzahlen",
        regional_key_desc: "Suche in Regionalschlüsseln",
        borough_name_desc: "Suche in Bezirksnamen",

        // Operator descriptions
        contains_desc: "Feld enthält den Wert",
        contains_not_desc: "Feld enthält den Wert nicht",
        equals_desc: "Feld entspricht dem Wert exakt",
        equals_not_desc: "Feld entspricht dem Wert nicht",
        starts_with_desc: "Feld beginnt mit dem Wert",
        ends_with_desc: "Feld endet mit dem Wert",

        // Other descriptions
        value_desc: "Der Suchwert (max. 255 Zeichen)",
        limit_desc: "Anzahl der zurückzugebenden Ergebnisse",
        fields_desc: "Kommagetrennte Liste der zurückzugebenden Felder",
        offset_desc: "Anzahl der zu überspringenden Ergebnisse (für Paginierung)",
        filters_desc: "JSON-Array von Filter-Objekten. Jeder Filter muss enthalten:",
        logic_desc: "Wie mehrere Filterbedingungen kombiniert werden",

        // Logic options
        and_logic: "Alle Bedingungen müssen erfüllt sein (Standard)",
        or_logic: "Eine beliebige Bedingung kann erfüllt sein",

        // Examples
        example: "Beispiel:",
        response: "Antwort:",
        simple_example: "Einfaches Beispiel (einzelner Filter in JSON):",
        multiple_and_example: "Mehrere Filter mit UND-Logik:",
        multiple_or_example: "Mehrere Filter mit ODER-Logik:",
        complex_example: "Komplexes Beispiel - Straßen in bestimmten PLZ ODER die \"Haupt\" enthalten:",

        // Sections
        available_fields_operators: "Verfügbare Felder und Operatoren",
        both_methods_desc: "Beide Methoden verwenden die gleichen Felder und Operatoren:",
        available_fields: "Verfügbare Felder:",
        available_operators: "Verfügbare Operatoren:",
        error_responses: "Fehlerantworten",

        // Error examples
        missing_value: "Fehlender Wert:",
        invalid_field: "Ungültiges Feld:",
        rate_limit: "Rate Limit überschritten:",
        invalid_json: "Ungültiges JSON in Filtern:",
        invalid_logic: "Ungültiger Logic-Parameter:",
        empty_value: "Leerer Wert im Filter:",

        // Footer
        impress: "Impressum",
        data_privacy: "Datenschutz",
        provided_with_love: "Bereitgestellt mit ♥ von",

        // Programming Examples
        programming_examples: "Programmiersprachen-Beispiele",
        programming_examples_desc: "Code-Beispiele für die Nutzung der German Streets API mit verschiedenen (Skript-)Sprachen:",
        javascript_example: "JavaScript (Node.js)",
        javascript_desc: "Mit axios für HTTP-Anfragen:",
        python_example: "Python",
        python_desc: "Mit der requests-Bibliothek:",
        php_example: "PHP",
        php_desc: "Mit file_get_contents (oder curl für erweiterte Nutzung):",
        curl_example: "cURL",
        curl_desc: "Kommandozeilen-Beispiele zum Testen:",
        basic_curl: "Einfache Suche:",
        advanced_curl: "Multi-Filter-Suche:"
    }
};

// Language management functions
function getPreferredLanguage() {
    // 1. Check localStorage for saved preference
    const saved = localStorage.getItem('api-docs-language');
    if (saved && (saved === 'en' || saved === 'de')) {
        return saved;
    }

    // 2. Check browser language
    const browserLang = navigator.language || navigator.languages[0];
    return browserLang.startsWith('de') ? 'de' : 'en';
}

function updateLanguage(lang) {
    // Update document language
    document.documentElement.lang = lang;

    // Update all translatable elements
    document.querySelectorAll('[data-translate]').forEach(element => {
        const key = element.getAttribute('data-translate');
        if (translations[lang][key]) {
            element.textContent = translations[lang][key];
        }
    });

    // Update active button state
    document.querySelectorAll('.lang-button').forEach(button => {
        button.classList.toggle('active', button.getAttribute('data-lang') === lang);
    });

    // Save preference
    localStorage.setItem('api-docs-language', lang);
}

function switchLanguage(lang) {
    updateLanguage(lang);
}

// Copies code from a .code block, handling syntax-highlighted and plain text.
function copyCodeFromButton(button) {
    const codeContainer = button.closest('.code');
    if (!codeContainer) return;

    let textToCopy;
    const preBlock = codeContainer.querySelector('pre[data-original-code]');

    if (preBlock) {
        textToCopy = preBlock.getAttribute('data-original-code');
    } else {
        const clone = codeContainer.cloneNode(true);
        const buttonInClone = clone.querySelector('.copy-btn');
        if (buttonInClone) {
            buttonInClone.remove();
        }
        textToCopy = clone.textContent.trim();
    }

    navigator.clipboard.writeText(textToCopy).then(() => {
        const originalIcon = button.innerHTML;
        button.innerHTML = '<span class="mdi mdi-check"></span>';
        button.disabled = true;
        setTimeout(() => {
            button.innerHTML = originalIcon;
            button.disabled = false;
        }, 1500);
    }).catch(err => {
        console.error('Could not copy text: ', err);
        const textArea = document.createElement('textarea');
        textArea.value = textToCopy;
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        try {
            document.execCommand('copy');
            const originalIcon = button.innerHTML;
            button.innerHTML = '<span class="mdi mdi-check"></span>';
            button.disabled = true;
            setTimeout(() => {
                button.innerHTML = originalIcon;
                button.disabled = false;
            }, 1500);
        } catch (e) {
            console.error('Fallback copy failed: ', e);
        }
        document.body.removeChild(textArea);
    });
}

// Initialize language on page load
document.addEventListener('DOMContentLoaded', function() {
    const preferredLang = getPreferredLanguage();
    updateLanguage(preferredLang);
});
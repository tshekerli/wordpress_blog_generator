document.addEventListener('DOMContentLoaded', function () {
    var generateSectionsBtn = document.querySelector('.aig-button-generate-sections');
    var titleInput = document.getElementById('post-title');
    var evaluationDataStore = null; // To store evaluation data

    function replacePlaceholders(template, values) {
        // Added new placeholders for evaluation data
        const allPlaceholders = [
            'TOPIC', 'TITLE', 'LANGUAGE', 'WRITING_STYLE', 'WRITING_TONE',
            'SECTIONS_COUNT', 'INTENT', 'AUDIENCE', 'AUDIENCE_LEVEL',
            'KEY_ASPECTS', 'SUGGESTED_SECTIONS', 'SUGGESTED_TITLES'
        ];
        const regex = new RegExp(`{(${allPlaceholders.join('|')})}`, 'g');
        return template.replace(regex, function (match, p1) {
            // For array values like KEY_ASPECTS, SUGGESTED_SECTIONS, SUGGESTED_TITLES, join them.
            if (Array.isArray(values[p1])) {
                if (p1 === 'SUGGESTED_SECTIONS') return values[p1].join('\\n## '); // Format for markdown
                if (p1 === 'SUGGESTED_TITLES') return values[p1].join('\\n - '); // Format for list
                return values[p1].join(', ');
            }
            return values[p1] !== undefined ? values[p1] : match;
        });
    }
function getLangAndGeoCodes(selectedLanguage) {
    let hl = 'en'; // Default language code
    let gl = 'US'; // Default geo-location code

    if (selectedLanguage) {
        const langInput = selectedLanguage.toLowerCase().trim();

        // Comprehensive map for language names/codes to hl and gl codes.
        // Keys should match the expected 'value' from the #select-language dropdown (lowercased).
        // GL codes are based on the provided JSON where applicable.
        const languageMap = {
            // Standard English variations
            'english': { hl: 'en', gl: 'US' },
            'english (us)': { hl: 'en-US', gl: 'US' },
            'english (uk)': { hl: 'en-GB', gl: 'GB' },
            'english (united kingdom)': { hl: 'en-GB', gl: 'GB' },
            'english (canada)': { hl: 'en-CA', gl: 'CA' },
            'english (australia)': { hl: 'en-AU', gl: 'AU' },
            'english (ireland)': { hl: 'en-IE', gl: 'IE' },
            'english (south africa)': { hl: 'en-ZA', gl: 'ZA' },
            'english (new zealand)': { hl: 'en-NZ', gl: 'NZ' },

            // Specific languages from user context / common usage
            'azeri': { hl: 'az', gl: 'AZ' },
            'azerbaijani': { hl: 'az', gl: 'AZ' },
            'bulgarian': { hl: 'bg', gl: 'BG' },
            'german': { hl: 'de', gl: 'DE' },
            'german (austria)': { hl: 'de-AT', gl: 'AT' },
            'german (switzerland)': { hl: 'de-CH', gl: 'CH' },
            'spanish': { hl: 'es', gl: 'ES' },
            'spanish (mexico)': { hl: 'es-MX', gl: 'MX' },
            'spanish (argentina)': { hl: 'es-AR', gl: 'AR' },
            'french': { hl: 'fr', gl: 'FR' },
            'french (canada)': { hl: 'fr-CA', gl: 'CA' },
            'french (belgium)': { hl: 'fr-BE', gl: 'BE' },
            'french (switzerland)': { hl: 'fr-CH', gl: 'CH' },
            'italian': { hl: 'it', gl: 'IT' },
            'turkish': { hl: 'tr', gl: 'TR' },
            'russian': { hl: 'ru', gl: 'RU' },
            'portuguese': { hl: 'pt', gl: 'PT' },
            'portuguese (brazil)': { hl: 'pt-BR', gl: 'BR' },
            'dutch': { hl: 'nl', gl: 'NL' },
            'dutch (belgium)': { hl: 'nl-BE', gl: 'BE' },
            'chinese (simplified)': { hl: 'zh-CN', gl: 'CN' },
            'chinese (traditional)': { hl: 'zh-TW', gl: 'TW' },
            'japanese': { hl: 'ja', gl: 'JP' },
            'korean': { hl: 'ko', gl: 'KR' },
            'arabic': { hl: 'ar', gl: 'AE' }, // Defaulting Arabic to UAE, common for services
            'arabic (saudi arabia)': { hl: 'ar-SA', gl: 'SA' },
            'arabic (egypt)': { hl: 'ar-EG', gl: 'EG' },
            'hindi': { hl: 'hi', gl: 'IN' },
            'polish': { hl: 'pl', gl: 'PL' },
            'swedish': { hl: 'sv', gl: 'SE' },
            'norwegian': { hl: 'no', gl: 'NO' }, // 'nb' is also common for Bokmål
            'danish': { hl: 'da', gl: 'DK' },
            'finnish': { hl: 'fi', gl: 'FI' },
            'greek': { hl: 'el', gl: 'GR' },
            'czech': { hl: 'cs', gl: 'CZ' },
            'hungarian': { hl: 'hu', gl: 'HU' },
            'romanian': { hl: 'ro', gl: 'RO' },
            'thai': { hl: 'th', gl: 'TH' },
            'vietnamese': { hl: 'vi', gl: 'VN' },
            'indonesian': { hl: 'id', gl: 'ID' },
            'malay': { hl: 'ms', gl: 'MY' },
            'hebrew': { hl: 'he', gl: 'IL' }, // Google often uses 'iw' for Hebrew internally

            // Adding more based on the provided country list, assuming language name matches country name
            // and language code often matches country code (needs verification for each)
            'afrikaans': { hl: 'af', gl: 'ZA' }, // South Africa
            'albanian': { hl: 'sq', gl: 'AL' },
            'armenian': { hl: 'hy', gl: 'AM' },
            'basque': { hl: 'eu', gl: 'ES' }, // Primarily Spain
            'belarusian': { hl: 'be', gl: 'BY' },
            'bengali': { hl: 'bn', gl: 'BD' }, // Bangladesh
            'bosnian': { hl: 'bs', gl: 'BA' },
            'catalan': { hl: 'ca', gl: 'ES' }, // Primarily Spain (Andorra AD also)
            'croatian': { hl: 'hr', gl: 'HR' },
            'estonian': { hl: 'et', gl: 'EE' },
            'georgian': { hl: 'ka', gl: 'GE' },
            'icelandic': { hl: 'is', gl: 'IS' },
            'irish': { hl: 'ga', gl: 'IE' },
            'kazakh': { hl: 'kk', gl: 'KZ' },
            'kyrgyz': { hl: 'ky', gl: 'KG' },
            'lao': { hl: 'lo', gl: 'LA' },
            'latvian': { hl: 'lv', gl: 'LV' },
            'lithuanian': { hl: 'lt', gl: 'LT' },
            'luxembourgish': { hl: 'lb', gl: 'LU'},
            'macedonian': { hl: 'mk', gl: 'MK' },
            'maltese': { hl: 'mt', gl: 'MT' },
            'mongolian': { hl: 'mn', gl: 'MN' },
            'nepali': { hl: 'ne', gl: 'NP' },
            'persian': { hl: 'fa', gl: 'IR' },
            'serbian': { hl: 'sr', gl: 'RS' },
            'slovak': { hl: 'sk', gl: 'SK' },
            'slovenian': { hl: 'sl', gl: 'SI' },
            'swahili': { hl: 'sw', gl: 'KE' }, // Kenya, Tanzania, etc.
            'tajik': { hl: 'tg', gl: 'TJ' },
            'ukrainian': { hl: 'uk', gl: 'UA' },
            'urdu': { hl: 'ur', gl: 'PK' }, // Pakistan, India
            'uzbek': { hl: 'uz', gl: 'UZ' },
            'welsh': { hl: 'cy', gl: 'GB' } // Wales is in GB
        };

        if (languageMap[langInput]) {
            hl = languageMap[langInput].hl;
            gl = languageMap[langInput].gl;
        } else if (langInput.includes('-')) {
            const parts = langInput.split('-');
            // Standard lang-COUNTRY format e.g. en-gb, de-at
            if (parts.length === 2 && parts[0].length === 2 && parts[1].length === 2) {
                hl = langInput; // Google accepts 'en-gb' as hl
                gl = parts[1].toUpperCase();
            }
            // If only first part is a 2-letter lang code e.g. en-test -> hl=en, gl=US (default for en)
            else if (parts.length > 0 && parts[0].length === 2) {
                hl = parts[0];
                gl = parts[0].toUpperCase(); // Fallback gl to the country code of the language
                if (hl === 'en') gl = 'US'; // Default 'en' to US if not specified otherwise
            }
        } else if (langInput.length === 2) {
            // Simple 2-letter language code e.g. de, fr, bg
            hl = langInput;
            gl = langInput.toUpperCase();
            if (hl === 'en' && gl === 'EN') { // Ensure 'en' alone defaults to US for gl
                gl = 'US';
            }
        }
        // If langInput is a full name not in languageMap or a code not fitting patterns,
        // it will use the initial defaults 'en'/'US'.
        // This is safer than passing an unsupported string as 'hl' to Google.
    }
    return { hl, gl };
}

    if (titleInput && generateSectionsBtn) {
        titleInput.addEventListener('input', function () {
            generateSectionsBtn.disabled = titleInput.value.trim() === '';
        });
    }

    window.generateSections = function (passedEvaluationData = null) {
        return new Promise(function (resolvePromise, rejectPromise) { // Renamed resolve, reject for clarity
            if (!generateSectionsBtn) {
                rejectPromise(new Error('Generate sections button not found'));
                return;
            }

            var currentSubject = document.getElementById('topic-message')?.value || '';
            var selectedLanguage = document.getElementById('select-language')?.value || '';
            var model = document.getElementById('language-model-select')?.value || 'gpt-4o';
            var sectionCount = document.getElementById('count-post-section')?.value || 5;
            var selectedStyle = document.getElementById('select-style')?.value || ''; // User's selection from UI
            var selectedTone = document.getElementById('select-tone')?.value || '';     // User's selection from UI

            if (!currentSubject) {
                alert('Please enter a subject.');
                if (generateSectionsBtn) {
                    generateSectionsBtn.disabled = false;
                    // generateSectionsBtn.textContent = originalButtonText; // originalButtonText not defined here
                }
                rejectPromise(new Error('Subject is empty'));
                return;
            }
            
            var originalButtonText = generateSectionsBtn.textContent; // Define here
            generateSectionsBtn.disabled = true;
            generateSectionsBtn.textContent = 'Evaluating Keyword...';

            // Function to proceed with section generation
            function proceedWithSectionGeneration(evalData) {
                evaluationDataStore = evalData; // Store it globally if needed by other functions
                console.log("Keyword Evaluation Successful:", evaluationDataStore);
                generateSectionsBtn.textContent = 'Generating Sections...';

                var dataForSections = {
                    subject: currentSubject, // Original keyword
                    section_count: sectionCount,
                    language: selectedLanguage,
                    style: selectedStyle,
                    tone: selectedTone,
                    evaluation_data: evaluationDataStore // Pass the whole evaluation object
                };

                var sectionTemplateRaw = document.getElementById('prompt-section-template')?.value || '';
                var placeholders = {
                    TOPIC: currentSubject,
                    LANGUAGE: selectedLanguage,
                    WRITING_STYLE: selectedStyle, // Use user's selection for template
                    WRITING_TONE: selectedTone,     // Use user's selection for template
                    SECTIONS_COUNT: sectionCount
                };
                if (evaluationDataStore) {
                    placeholders.INTENT = evaluationDataStore.intent;
                    placeholders.AUDIENCE = evaluationDataStore.audience;
                    placeholders.AUDIENCE_LEVEL = evaluationDataStore.audience_level;
                    placeholders.KEY_ASPECTS = evaluationDataStore.key_aspects;
                    placeholders.SUGGESTED_SECTIONS = evaluationDataStore.suggested_section_names;
                }
                var sectionPrompt = replacePlaceholders(sectionTemplateRaw, placeholders);
                
                var sectionsXhr = new XMLHttpRequest();
                sectionsXhr.open('POST', ajaxurl, true);
                sectionsXhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
                
                sectionsXhr.onload = function () {
                    if (sectionsXhr.status >= 200 && sectionsXhr.status < 300) {
                        try {
                            var sectionsResponse = JSON.parse(sectionsXhr.responseText);
                            if (sectionsResponse.success && sectionsResponse.data.sections) {
                                var sectionsTextarea = document.getElementById('post-section');
                                sectionsTextarea.value = sectionsResponse.data.sections;
                                sectionsTextarea.style.height = 'auto';
                                sectionsTextarea.style.height = (sectionsTextarea.scrollHeight) + 'px';
                                
                                var contentBtn = document.querySelector('.aig-button-generate-content');
                                if (contentBtn) contentBtn.disabled = false;
                                var contentTextarea = document.getElementById('post-content');
                                if (contentTextarea) contentTextarea.disabled = false;
                                var titleBtn = document.getElementById('aig-generate-title-btn');
                                if (titleBtn) titleBtn.disabled = false;

                                resolvePromise(evaluationDataStore); // Resolve with evaluation data
                            } else {
                                alert('Error generating sections: ' + (sectionsResponse.data || 'Unknown error'));
                                rejectPromise(new Error(sectionsResponse.data || 'Error generating sections'));
                            }
                        } catch (e) {
                            alert('Invalid response from server when generating sections.');
                            rejectPromise(e);
                        }
                    } else {
                        alert('Sections request failed. Status: ' + sectionsXhr.status);
                        rejectPromise(new Error('Sections request failed. Status: ' + sectionsXhr.status));
                    }
                    generateSectionsBtn.disabled = false;
                    generateSectionsBtn.textContent = originalButtonText;
                };
                sectionsXhr.onerror = function () {
                    alert('Network error during sections generation.');
                    generateSectionsBtn.disabled = false;
                    generateSectionsBtn.textContent = originalButtonText;
                    rejectPromise(new Error('Network error during sections generation.'));
                };
                sectionsXhr.send('action=aig_generate_sections&model=' + encodeURIComponent(model) +
                    '&data=' + encodeURIComponent(JSON.stringify(dataForSections)) +
                    '&prompt=' + encodeURIComponent(sectionPrompt));
            }

            if (passedEvaluationData) {
                // If evaluation data is passed (e.g., from generateAll), use it directly
                console.log("Using passed evaluation data for sections.");
                proceedWithSectionGeneration(passedEvaluationData);
            } else {
                // Otherwise, perform evaluation first
                var evaluationXhr = new XMLHttpRequest();
                evaluationXhr.open('POST', ajaxurl, true);
                evaluationXhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
                evaluationXhr.onload = function () {
                    if (evaluationXhr.status >= 200 && evaluationXhr.status < 300) {
                        try {
                            var evalResponse = JSON.parse(evaluationXhr.responseText);
                            if (evalResponse.success) {
                                proceedWithSectionGeneration(evalResponse.data);
                            } else {
                                alert('Error evaluating keyword: ' + (evalResponse.data || 'Unknown error'));
                                generateSectionsBtn.disabled = false;
                                generateSectionsBtn.textContent = originalButtonText;
                                rejectPromise(new Error(evalResponse.data || 'Error evaluating keyword'));
                            }
                        } catch (e) {
                            alert('Invalid response from server during keyword evaluation.');
                            generateSectionsBtn.disabled = false;
                            generateSectionsBtn.textContent = originalButtonText;
                            rejectPromise(e);
                        }
                    } else {
                        alert('Keyword evaluation request failed. Status: ' + evaluationXhr.status);
                        generateSectionsBtn.disabled = false;
                        generateSectionsBtn.textContent = originalButtonText;
                        rejectPromise(new Error('Keyword evaluation request failed. Status: ' + evaluationXhr.status));
                    }
                };
                evaluationXhr.onerror = function () {
                    alert('Network error during keyword evaluation.');
                    generateSectionsBtn.disabled = false;
                    generateSectionsBtn.textContent = originalButtonText;
                    rejectPromise(new Error('Network error during keyword evaluation.'));
                };
                evaluationXhr.send('action=aig_evaluate_keyword&keyword=' + encodeURIComponent(currentSubject) +
                                   '&language=' + encodeURIComponent(selectedLanguage) +
                                   '&model=' + encodeURIComponent(model) +
                                   '&desired_section_count=' + encodeURIComponent(sectionCount)); // Added sectionCount here
            }
        });
    };
    
    if (generateSectionsBtn) {
        generateSectionsBtn.addEventListener('click', function (event) {
            event.preventDefault();
            if (typeof window.generateSections === 'function') {
                generateSectionsBtn.disabled = true;
                var originalText = generateSectionsBtn.textContent;
                generateSectionsBtn.textContent = 'Generating...';

                var runningGeneration = generateSectionsBtn.closest('.section-content').querySelector('.running-generation');
                if (runningGeneration) runningGeneration.style.display = 'block';

                window.generateSections().then(() => {
                    generateSectionsBtn.disabled = false;
                    generateSectionsBtn.textContent = originalText;
                    if (runningGeneration) runningGeneration.style.display = 'none';
                }).catch((error) => {
                    alert('Error generating sections: ' + error.message);
                    generateSectionsBtn.disabled = false;
                    generateSectionsBtn.textContent = originalText;
                    if (runningGeneration) runningGeneration.style.display = 'none';
                });
            } else {
                alert('Generate sections function is not available.');
            }
        });
    }
});
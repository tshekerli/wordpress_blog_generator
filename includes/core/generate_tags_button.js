console.log('generate_tags_button.js loaded');
document.addEventListener('DOMContentLoaded', function () {
    var tagsBtn = document.querySelector('.aig-button-generate-tags');
    if (!tagsBtn) return;

    function getLangAndGeoCodes(selectedLanguage) {
        let hl = 'en'; // Default language code
        let gl = 'US'; // Default geo-location code

        if (selectedLanguage) {
            const langInput = selectedLanguage.toLowerCase().trim();
            const languageMap = {
                'english': { hl: 'en', gl: 'US' }, 'english (us)': { hl: 'en-US', gl: 'US' },
                'english (uk)': { hl: 'en-GB', gl: 'GB' }, 'english (united kingdom)': { hl: 'en-GB', gl: 'GB' },
                'english (canada)': { hl: 'en-CA', gl: 'CA' }, 'english (australia)': { hl: 'en-AU', gl: 'AU' },
                'english (ireland)': { hl: 'en-IE', gl: 'IE' }, 'english (south africa)': { hl: 'en-ZA', gl: 'ZA' },
                'english (new zealand)': { hl: 'en-NZ', gl: 'NZ' }, 'azeri': { hl: 'az', gl: 'AZ' },
                'azerbaijani': { hl: 'az', gl: 'AZ' }, 'bulgarian': { hl: 'bg', gl: 'BG' },
                'german': { hl: 'de', gl: 'DE' }, 'german (austria)': { hl: 'de-AT', gl: 'AT' },
                'german (switzerland)': { hl: 'de-CH', gl: 'CH' }, 'spanish': { hl: 'es', gl: 'ES' },
                'spanish (mexico)': { hl: 'es-MX', gl: 'MX' }, 'spanish (argentina)': { hl: 'es-AR', gl: 'AR' },
                'french': { hl: 'fr', gl: 'FR' }, 'french (canada)': { hl: 'fr-CA', gl: 'CA' },
                'french (belgium)': { hl: 'fr-BE', gl: 'BE' }, 'french (switzerland)': { hl: 'fr-CH', gl: 'CH' },
                'italian': { hl: 'it', gl: 'IT' }, 'turkish': { hl: 'tr', gl: 'TR' },
                'russian': { hl: 'ru', gl: 'RU' }, 'portuguese': { hl: 'pt', gl: 'PT' },
                'portuguese (brazil)': { hl: 'pt-BR', gl: 'BR' }, 'dutch': { hl: 'nl', gl: 'NL' },
                'dutch (belgium)': { hl: 'nl-BE', gl: 'BE' }, 'chinese (simplified)': { hl: 'zh-CN', gl: 'CN' },
                'chinese (traditional)': { hl: 'zh-TW', gl: 'TW' }, 'japanese': { hl: 'ja', gl: 'JP' },
                'korean': { hl: 'ko', gl: 'KR' }, 'arabic': { hl: 'ar', gl: 'AE' },
                'arabic (saudi arabia)': { hl: 'ar-SA', gl: 'SA' }, 'arabic (egypt)': { hl: 'ar-EG', gl: 'EG' },
                'hindi': { hl: 'hi', gl: 'IN' }, 'polish': { hl: 'pl', gl: 'PL' },
                'swedish': { hl: 'sv', gl: 'SE' }, 'norwegian': { hl: 'no', gl: 'NO' },
                'danish': { hl: 'da', gl: 'DK' }, 'finnish': { hl: 'fi', gl: 'FI' },
                'greek': { hl: 'el', gl: 'GR' }, 'czech': { hl: 'cs', gl: 'CZ' },
                'hungarian': { hl: 'hu', gl: 'HU' }, 'romanian': { hl: 'ro', gl: 'RO' },
                'thai': { hl: 'th', gl: 'TH' }, 'vietnamese': { hl: 'vi', gl: 'VN' },
                'indonesian': { hl: 'id', gl: 'ID' }, 'malay': { hl: 'ms', gl: 'MY' },
                'hebrew': { hl: 'he', gl: 'IL' }, 'afrikaans': { hl: 'af', gl: 'ZA' },
                'albanian': { hl: 'sq', gl: 'AL' }, 'armenian': { hl: 'hy', gl: 'AM' },
                'basque': { hl: 'eu', gl: 'ES' }, 'belarusian': { hl: 'be', gl: 'BY' },
                'bengali': { hl: 'bn', gl: 'BD' }, 'bosnian': { hl: 'bs', gl: 'BA' },
                'catalan': { hl: 'ca', gl: 'ES' }, 'croatian': { hl: 'hr', gl: 'HR' },
                'estonian': { hl: 'et', gl: 'EE' }, 'georgian': { hl: 'ka', gl: 'GE' },
                'icelandic': { hl: 'is', gl: 'IS' }, 'irish': { hl: 'ga', gl: 'IE' },
                'kazakh': { hl: 'kk', gl: 'KZ' }, 'kyrgyz': { hl: 'ky', gl: 'KG' },
                'lao': { hl: 'lo', gl: 'LA' }, 'latvian': { hl: 'lv', gl: 'LV' },
                'lithuanian': { hl: 'lt', gl: 'LT' }, 'luxembourgish': { hl: 'lb', gl: 'LU'},
                'macedonian': { hl: 'mk', gl: 'MK' }, 'maltese': { hl: 'mt', gl: 'MT' },
                'mongolian': { hl: 'mn', gl: 'MN' }, 'nepali': { hl: 'ne', gl: 'NP' },
                'persian': { hl: 'fa', gl: 'IR' }, 'serbian': { hl: 'sr', gl: 'RS' },
                'slovak': { hl: 'sk', gl: 'SK' }, 'slovenian': { hl: 'sl', gl: 'SI' },
                'swahili': { hl: 'sw', gl: 'KE' }, 'tajik': { hl: 'tg', gl: 'TJ' },
                'ukrainian': { hl: 'uk', gl: 'UA' }, 'urdu': { hl: 'ur', gl: 'PK' },
                'uzbek': { hl: 'uz', gl: 'UZ' }, 'welsh': { hl: 'cy', gl: 'GB' }
            };
            if (languageMap[langInput]) {
                hl = languageMap[langInput].hl;
                gl = languageMap[langInput].gl;
            } else if (langInput.includes('-')) {
                const parts = langInput.split('-');
                if (parts.length === 2 && parts[0].length === 2 && parts[1].length === 2) {
                    hl = langInput; gl = parts[1].toUpperCase();
                } else if (parts.length > 0 && parts[0].length === 2) {
                    hl = parts[0]; gl = parts[0].toUpperCase();
                    if (hl === 'en') gl = 'US';
                }
            } else if (langInput.length === 2) {
                hl = langInput; gl = langInput.toUpperCase();
                if (hl === 'en' && gl === 'EN') gl = 'US';
            }
        }
        return { hl, gl };
    }

    function fetchGoogleSuggestQueries(subject, hl, gl) {
        return new Promise(function (resolve, reject) {
            if (!subject || subject.trim() === '') {
                resolve([]); // Resolve with empty array if subject is empty
                return;
            }
            var callbackName = 'jsonp_callback_tags_' + Math.round(100000 * Math.random());
            window[callbackName] = function (response) {
                try {
                    if (Array.isArray(response) && response.length > 1 && Array.isArray(response[1])) {
                        var suggestions = response[1].slice(0, 10); // Get top 10 suggestions
                        resolve(suggestions);
                    } else {
                        resolve([subject]); // Fallback to subject itself
                    }
                } catch (e) {
                    resolve([subject]); // Fallback on error
                }
                // Clean up
                delete window[callbackName];
                if (script && script.parentNode) {
                    script.remove();
                }
            };

            var url = `https://suggestqueries.google.com/complete/search?client=firefox&q=${encodeURIComponent(subject)}&hl=${hl}&gl=${gl}&callback=${callbackName}`;
            var script = document.createElement('script');
            script.src = url;
            script.onerror = function () {
                resolve([subject]); // Fallback on network error
                delete window[callbackName];
                if (script && script.parentNode) {
                    script.remove();
                }
            };
            document.body.appendChild(script);
        });
    }

    // Create window.generateTags function
    window.generateTags = function(passedEvaluationData = null) {
        return new Promise(async function (resolvePromise, rejectPromise) {
            if (!tagsBtn) {
                rejectPromise(new Error("Tags button not found."));
                return;
            }

            tagsBtn.disabled = true;
            var originalButtonText = tagsBtn.textContent;
            tagsBtn.textContent = 'Fetching suggestions...';

            var runningGeneration = tagsBtn.closest('.section-content').querySelector('.running-generation');
            if (runningGeneration) runningGeneration.style.display = 'block';

            var titleText = document.getElementById('post-title')?.value || '';
            var subjectText = document.getElementById('topic-message')?.value || '';
            var selectedLanguage = document.getElementById('select-language')?.value || '';
            var model = document.getElementById('language-model-select')?.value || 'gpt-4o';

            const { hl, gl } = getLangAndGeoCodes(selectedLanguage);
            var keywordsString = '';

            try {
                if (subjectText) { // Only fetch suggestions if there's a subject
                    const subjectSuggestions = await fetchGoogleSuggestQueries(subjectText, hl, gl);
                    keywordsString = [...new Set(subjectSuggestions)].join(', ');
                }
                
                if (!keywordsString && subjectText) { // Fallback if suggestions are empty but subject exists
                    keywordsString = subjectText;
                }
                // If keywordsString is still empty, it means subjectText was empty or yielded no results.
                // The backend prompt for tags can handle empty keywordsString.

                tagsBtn.textContent = 'Generating tags...';

                var data = {
                    title: titleText,
                    keywords: keywordsString, // From Google Suggest or subject
                    language: selectedLanguage,
                    style: document.getElementById('select-style')?.value || '',
                    tone: document.getElementById('select-tone')?.value || '',
                    subject: subjectText // Pass original subject for backend prompt if needed
                };

                var tagsField = document.getElementById('post-tags');
                if (tagsField && tagsField.value.trim() !== '') {
                    data.existing_content = tagsField.value.trim();
                }

                var evaluationDataForBackend = passedEvaluationData || window.evaluationDataStore || null;
                if (evaluationDataForBackend) {
                    data.evaluation_data = evaluationDataForBackend;
                    console.log("Generating tags with evaluation data:", evaluationDataForBackend);
                } else {
                    console.log("Generating tags without specific evaluation data.");
                }
                
                var xhr = new XMLHttpRequest();
                xhr.open('POST', ajaxurl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');

                xhr.onload = function () {
                    tagsBtn.disabled = false;
                    tagsBtn.textContent = originalButtonText;
                    if (runningGeneration) runningGeneration.style.display = 'none';

                    if (xhr.status >= 200 && xhr.status < 300) {
                        try {
                            var response = JSON.parse(xhr.responseText);
                            if (response.success && response.data.tags) {
                                var tagsTextarea = document.getElementById('post-tags');
                                // Capitalization logic can be kept or moved to backend
                                var capitalizedTags = response.data.tags.split(',')
                                    .map(tag => tag.trim()
                                        .split(' ')
                                        .map(word => word.charAt(0).toUpperCase() + word.slice(1).toLowerCase())
                                        .join(' '))
                                    .join(', ');
                                tagsTextarea.value = capitalizedTags;
                                tagsTextarea.style.height = 'auto';
                                tagsTextarea.style.height = (tagsTextarea.scrollHeight) + 'px';
                                tagsTextarea.disabled = false;

                                var createPostBtn = document.querySelector('.aig-button-create-post');
                                if (createPostBtn) createPostBtn.disabled = false;
                                resolvePromise(evaluationDataForBackend); // Resolve with eval data
                            } else {
                                alert('Error generating tags: ' + (response.data || 'Unknown error'));
                                rejectPromise(new Error(response.data || 'Unknown error'));
                            }
                        } catch (e) {
                            alert('Invalid response from server when generating tags.');
                            rejectPromise(e);
                        }
                    } else {
                        alert('Tags request failed. Status: ' + xhr.status);
                        rejectPromise(new Error('Tags request failed. Status: ' + xhr.status));
                    }
                };

                xhr.onerror = function () {
                    tagsBtn.disabled = false;
                    tagsBtn.textContent = originalButtonText;
                    if (runningGeneration) runningGeneration.style.display = 'none';
                    alert('Network error during tags generation. Please try again.');
                    rejectPromise(new Error('Network error'));
                };

                // The prompt template from the UI will be used by the backend.
                // We just send the data, including evaluation_data.
                // The PHP `aig_generate_tags` will need to be updated to use `evaluation_data` in its prompt construction.
                var promptTemplateForTags = document.getElementById('prompt-tags-template')?.value || '';
                // For tags, the prompt is usually simpler and might not need all evaluation data directly.
                // The backend will construct the final prompt.
                // We pass the raw template so backend can decide how to use it with all available data.

                var params = new URLSearchParams();
                params.append('action', 'aig_generate_tags');
                params.append('model', model);
                params.append('data', JSON.stringify(data)); // data now includes evaluation_data
                params.append('prompt', promptTemplateForTags); // Send the template itself
                
                xhr.send(params.toString());

            } catch (error) {
                console.error("Error fetching suggestions for tags:", error);
                alert('Error fetching suggestions. Please try again.');
                tagsBtn.disabled = false;
                tagsBtn.textContent = originalButtonText;
                if (runningGeneration) runningGeneration.style.display = 'none';
                rejectPromise(error);
            }
        });
    }; // End of window.generateTags

    // Attach event listener to the button
    tagsBtn.addEventListener('click', function (event) {
        event.preventDefault();
        if (typeof window.generateTags === 'function') {
            window.generateTags().catch(function(error) {
                console.error("Error generating tags via button click:", error);
            });
        } else {
            alert('generateTags function not defined');
        }
    });
});
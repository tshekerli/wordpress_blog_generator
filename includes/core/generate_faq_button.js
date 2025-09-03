console.log('generate_faq_button.js loaded');

document.addEventListener('DOMContentLoaded', function () {
    var faqBtn = document.querySelector('.aig-button-generate-faq');

    // Placeholder replacement function (can be shared globally later)
    function replacePlaceholders(template, values) {
        const allPlaceholders = [
            'TITLE', 'CONTENT', 'SECTIONS', 'EXCERPT', 'LANGUAGE', 
            'WRITING_STYLE', 'WRITING_TONE', 'TOPIC',
            'INTENT', 'AUDIENCE', 'AUDIENCE_LEVEL', 'KEY_ASPECTS'
        ];
        const regex = new RegExp(`{(${allPlaceholders.join('|')})}`, 'gi');
        return template.replace(regex, function (match, p1) {
            var key = p1.toUpperCase();
            if (Array.isArray(values[key])) {
                return values[key].join(', ');
            }
            return values[key] !== undefined ? values[key] : match;
        });
    }

    window.generateFaq = function(passedEvaluationData = null) {
        return new Promise(function(resolvePromise, rejectPromise) {
            if (!faqBtn) {
                // If button not found on this specific page, maybe it's called programmatically.
                // For now, let's assume if called, the button context is expected for UI updates.
                // If generate_all calls this, faqBtn might be null if not on main page.
                // This needs careful handling if FAQ can be generated without its button present.
                // For now, we'll proceed assuming it's for the UI button or generate_all context.
            }

            var originalButtonText = "";
            if (faqBtn) {
                originalButtonText = faqBtn.textContent;
                faqBtn.disabled = true;
                faqBtn.textContent = 'Generating FAQ...';
            }
            
            var runningGeneration = faqBtn ? faqBtn.closest('.section-content').querySelector('.running-generation') : null;
            if (runningGeneration) runningGeneration.style.display = 'block';

            var data = {
                title: document.getElementById('post-title')?.value || '',
                content: document.getElementById('post-content')?.value || '',
                sections: document.getElementById('post-section')?.value || '',
                excerpt: document.getElementById('post-excerpt')?.value || '',
                language: document.getElementById('select-language')?.value || '',
                style: document.getElementById('select-style')?.value || '',
                tone: document.getElementById('select-tone')?.value || ''
            };

            var faqField = document.getElementById('post-faq');
            if (faqField && faqField.value.trim() !== '') {
                data.existing_content = faqField.value.trim();
            }

            var evaluationDataForBackend = passedEvaluationData || window.evaluationDataStore || null;
            if (evaluationDataForBackend) {
                data.evaluation_data = evaluationDataForBackend;
                console.log("Generating FAQ with evaluation data:", evaluationDataForBackend);
            } else {
                console.log("Generating FAQ without specific evaluation data (relying on UI).");
                // Optionally, could trigger an evaluation here if essential and not available
            }

            var model = document.getElementById('language-model-select')?.value || 'gpt-4o';
            var promptTemplateRaw = document.getElementById('prompt-faq-template')?.value || '';
            
            var placeholderValues = {
                TITLE: data.title,
                CONTENT: data.content,
                SECTIONS: data.sections,
                EXCERPT: data.excerpt,
                LANGUAGE: data.language,
                WRITING_STYLE: data.style,
                WRITING_TONE: data.tone,
                TOPIC: document.getElementById('topic-message')?.value || data.title 
            };

            if (evaluationDataForBackend) {
                placeholderValues.INTENT = evaluationDataForBackend.intent;
                placeholderValues.AUDIENCE = evaluationDataForBackend.audience;
                placeholderValues.AUDIENCE_LEVEL = evaluationDataForBackend.audience_level;
                placeholderValues.KEY_ASPECTS = evaluationDataForBackend.key_aspects;
            }
            
            var finalPrompt = replacePlaceholders(promptTemplateRaw, placeholderValues);

            var xhr = new XMLHttpRequest();
            xhr.open('POST', ajaxurl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');

            xhr.onload = function () {
                if (faqBtn) {
                    faqBtn.disabled = false;
                    faqBtn.textContent = originalButtonText;
                }
                if (runningGeneration) runningGeneration.style.display = 'none';

                if (xhr.status >= 200 && xhr.status < 300) {
                    try {
                        var response = JSON.parse(xhr.responseText);
                        if (response.success && response.data.faq) {
                            var faqTextarea = document.getElementById('post-faq');
                            if (faqTextarea) {
                                faqTextarea.value = response.data.faq;
                                faqTextarea.style.height = 'auto';
                                faqTextarea.style.height = (faqTextarea.scrollHeight) + 'px';
                                faqTextarea.disabled = false;
                            }
                            resolvePromise(evaluationDataForBackend); // Resolve with eval data
                        } else {
                            alert('Error generating FAQ: ' + (response.data || 'Unknown error'));
                            rejectPromise(new Error(response.data || 'Error generating FAQ'));
                        }
                    } catch (e) {
                        alert('Invalid response from server when generating FAQ.');
                        rejectPromise(e);
                    }
                } else {
                    alert('FAQ request failed. Status: ' + xhr.status);
                    rejectPromise(new Error('FAQ request failed. Status: ' + xhr.status));
                }
            };

            xhr.onerror = function () {
                if (faqBtn) {
                    faqBtn.disabled = false;
                    faqBtn.textContent = originalButtonText;
                }
                if (runningGeneration) runningGeneration.style.display = 'none';
                alert('Network error during FAQ generation. Please try again.');
                rejectPromise(new Error('Network error'));
            };

            var params = new URLSearchParams();
            params.append('action', 'aig_generate_faq');
            params.append('model', model);
            params.append('data', JSON.stringify(data)); // data now includes evaluation_data
            params.append('prompt', finalPrompt);
            xhr.send(params.toString());
        });
    };

    // Attach event listener to the FAQ button if it exists
    if (faqBtn) {
        faqBtn.addEventListener('click', function(event) {
            event.preventDefault();
            if (typeof window.generateFaq === 'function') {
                window.generateFaq().catch(function(error) {
                    console.error("Error generating FAQ via button click:", error);
                });
            } else {
                alert('generateFaq function not available.');
            }
        });
    }

    // Logic for the new Refactor FAQ button
    var refactorFaqBtn = document.getElementById('aig-refactor-faq-btn');
    if (refactorFaqBtn) {
        refactorFaqBtn.addEventListener('click', function(event) {
            event.preventDefault();
            
            var faqTextarea = document.getElementById('post-faq');
            if (!faqTextarea || faqTextarea.value.trim() === '') {
                alert('FAQ content is empty. Nothing to refactor.');
                return;
            }

            var originalButtonText = this.textContent;
            this.disabled = true;
            this.textContent = 'Refactoring...';

            var xhr = new XMLHttpRequest();
            xhr.open('POST', ajaxurl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');

            var self = this; // To reference the button in callbacks

            xhr.onload = function() {
                self.disabled = false;
                self.textContent = originalButtonText;

                if (xhr.status >= 200 && xhr.status < 300) {
                    try {
                        var response = JSON.parse(xhr.responseText);
                        if (response.success && typeof response.data.faq !== 'undefined') {
                            faqTextarea.value = response.data.faq;
                            faqTextarea.style.height = 'auto';
                            faqTextarea.style.height = (faqTextarea.scrollHeight) + 'px';
                            // alert('FAQ refactored successfully!'); // Optional success message
                        } else {
                            alert('Error refactoring FAQ: ' + (response.data || 'Unknown error'));
                        }
                    } catch (e) {
                        alert('Invalid response from server when refactoring FAQ.');
                    }
                } else {
                    alert('FAQ refactor request failed. Status: ' + xhr.status);
                }
            };

            xhr.onerror = function() {
                self.disabled = false;
                self.textContent = originalButtonText;
                alert('Network error during FAQ refactoring. Please try again.');
            };

            var params = new URLSearchParams();
            params.append('action', 'aig_refactor_faq');
            params.append('faq_text', faqTextarea.value);
            var model = document.getElementById('language-model-select')?.value || 'gpt-4o'; // Get selected model
            params.append('model', model);
            // params.append('nonce', 'YOUR_NONCE_HERE'); // If you add nonce checking
            xhr.send(params.toString());
        });
    }
});
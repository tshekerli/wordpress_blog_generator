console.log('generate_excerpt_button.js loaded');

function replacePlaceholders(template, values) { // Updated to include evaluation placeholders
    const allPlaceholders = [
        'TOPIC', 'TITLE', 'LANGUAGE', 'WRITING_STYLE', 'WRITING_TONE',
        'SECTIONS', 'PARAGRAPHS_COUNT', 'EXCERPT', 'CONTENT',
        'SECTIONS_COUNT', 'INTENT', 'AUDIENCE', 'AUDIENCE_LEVEL',
        'KEY_ASPECTS', 'SUGGESTED_TITLES', 'SUGGESTED_SECTIONS'
    ];
    const regex = new RegExp(`{(${allPlaceholders.join('|')})}`, 'gi'); // Added gi for case-insensitivity
    return template.replace(regex, function (match, p1) {
        var key = p1.toUpperCase();
        if (Array.isArray(values[key])) {
            if (key === 'SUGGESTED_TITLES') return values[key].join('\n - ');
            if (key === 'KEY_ASPECTS') return values[key].join(', ');
            return values[key].join(', ');
        }
        return values[key] !== undefined ? values[key] : match;
    });
}

window.generateExcerpt = function (passedEvaluationData = null) { // Changed to window.generateExcerpt
    return new Promise(function (resolvePromise, rejectPromise) { // Renamed for clarity
        var data = {
            title: document.getElementById('post-title')?.value || '',
            content: document.getElementById('post-content')?.value || '', // Content is crucial for excerpt
            language: document.getElementById('select-language')?.value || '',
            style: document.getElementById('select-style')?.value || '',
            tone: document.getElementById('select-tone')?.value || ''
            // subject/topic can be added if needed by prompt template
        };

        var excerptField = document.getElementById('post-excerpt');
        if (excerptField && excerptField.value.trim() !== '') {
            data.existing_content = excerptField.value.trim();
        }

        var evaluationDataForBackend = passedEvaluationData || window.evaluationDataStore || null;
        if (evaluationDataForBackend) {
            data.evaluation_data = evaluationDataForBackend;
            // Optionally adjust style/tone based on evaluation for the prompt, if template uses them
            // data.style = evaluationDataForBackend.audience_level || data.style;
            // data.tone = evaluationDataForBackend.tone || data.tone;
            console.log("Generating excerpt with evaluation data:", evaluationDataForBackend);
        } else {
            console.log("Generating excerpt without specific evaluation data.");
        }

        var model = document.getElementById('language-model-select')?.value || 'gpt-4o';
        var excerptBtn = document.querySelector('.aig-button-generate-excerpt');
        var originalButtonText = ""; // Store original button text

        if (excerptBtn) {
            originalButtonText = excerptBtn.textContent;
            excerptBtn.disabled = true;
            excerptBtn.textContent = 'Generating...';

            var runningGeneration = excerptBtn.closest('.section-content').querySelector('.running-generation');
            if (runningGeneration) runningGeneration.style.display = 'block';
        }

        var excerptTemplateRaw = document.getElementById('prompt-excerpt-template')?.value || '';
        
        var placeholderValues = {
            TOPIC: document.getElementById('topic-message')?.value || '',
            TITLE: data.title,
            LANGUAGE: data.language,
            WRITING_STYLE: data.style,
            WRITING_TONE: data.tone,
            CONTENT: data.content // Make sure content is available for placeholder
        };
        if (evaluationDataForBackend) {
            placeholderValues.INTENT = evaluationDataForBackend.intent;
            placeholderValues.AUDIENCE = evaluationDataForBackend.audience;
            placeholderValues.AUDIENCE_LEVEL = evaluationDataForBackend.audience_level;
            placeholderValues.KEY_ASPECTS = evaluationDataForBackend.key_aspects;
        }
        var excerptPrompt = replacePlaceholders(excerptTemplateRaw, placeholderValues);

        var xhr = new XMLHttpRequest();
        xhr.open('POST', ajaxurl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');

        // Corrected: Single onload and onerror for the xhr object
        xhr.onload = function () {
            var runningGenerationDisplay = excerptBtn ? excerptBtn.closest('.section-content').querySelector('.running-generation') : null;
            
            if (excerptBtn) {
                excerptBtn.disabled = false;
                excerptBtn.textContent = originalButtonText;
            }
            if (runningGenerationDisplay) runningGenerationDisplay.style.display = 'none';

            if (xhr.status >= 200 && xhr.status < 300) {
                try {
                    var response = JSON.parse(xhr.responseText);
                    if (response.success && response.data.excerpt) {
                        var excerptTextarea = document.getElementById('post-excerpt');
                        excerptTextarea.value = response.data.excerpt;
                        excerptTextarea.style.height = 'auto';
                        excerptTextarea.style.height = (excerptTextarea.scrollHeight) + 'px';
                        excerptTextarea.disabled = false;

                        var createPostBtn = document.querySelector('.aig-button-create-post');
                        if (createPostBtn) createPostBtn.disabled = false;

                        resolvePromise(evaluationDataForBackend); // Resolve with eval data
                    } else {
                        alert('Error generating excerpt: ' + (response.data || 'Unknown error'));
                        rejectPromise(new Error(response.data || 'Unknown error'));
                    }
                } catch (e) {
                    alert('Invalid response from server when generating excerpt.');
                    rejectPromise(e);
                }
            } else {
                alert('Excerpt request failed. Status: ' + xhr.status);
                rejectPromise(new Error('Excerpt request failed. Status: ' + xhr.status));
            }
        };

        xhr.onerror = function () {
            var runningGenerationDisplay = excerptBtn ? excerptBtn.closest('.section-content').querySelector('.running-generation') : null;
            if (excerptBtn) {
                excerptBtn.disabled = false;
                excerptBtn.textContent = originalButtonText;
            }
            if (runningGenerationDisplay) runningGenerationDisplay.style.display = 'none';
            alert('Network error occurred during excerpt generation. Please try again.');
            rejectPromise(new Error('Network error'));
        };
            
        var params = new URLSearchParams();
        params.append('action', 'aig_generate_excerpt');
        params.append('model', model);
        params.append('data', JSON.stringify(data)); // data now includes evaluation_data if available
        params.append('prompt', excerptPrompt); // This is the populated custom prompt template
        xhr.send(params.toString());
    });
}; // End of window.generateExcerpt

document.addEventListener('DOMContentLoaded', function() { // Ensure this runs after DOM is loaded
    // The event listener should be attached to the button if it exists.
    // The previous global click listener was a bit broad.
    var generateExcerptBtnElem = document.querySelector('.aig-button-generate-excerpt');
    if (generateExcerptBtnElem) {
        generateExcerptBtnElem.addEventListener('click', function (event) {
            event.preventDefault();
            if (typeof window.generateExcerpt === 'function') {
                window.generateExcerpt().catch(function (error) { // Call with no args, it will try window.evaluationDataStore
                    console.error('Error generating excerpt via button click:', error);
                });
            } else {
                alert('generateExcerpt function not defined');
            }
        });
    }
});
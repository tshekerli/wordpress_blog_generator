document.addEventListener('DOMContentLoaded', function () {
    var generateContentBtn = document.querySelector('.aig-button-generate-content');

    window.generateContent = function (passedEvaluationData = null) { // Accept evaluationData
        return new Promise(function (resolvePromise, rejectPromise) { // Renamed for clarity
            if (!generateContentBtn) {
                rejectPromise(new Error('Generate content button not found'));
                return;
            }
            var originalButtonText = generateContentBtn.textContent; // Store original text
            generateContentBtn.disabled = true;
            generateContentBtn.textContent = 'Generating content...';
            
            var currentSubject = document.getElementById('topic-message')?.value || ''; // Still useful for context if no eval data
            var data = {
                subject: currentSubject,
                title: document.getElementById('post-title')?.value || '',
                sections: document.getElementById('post-section')?.value || '',
                paragraph_count: document.getElementById('count-post-content')?.value || 1,
                language: document.getElementById('select-language')?.value || '',
                style: document.getElementById('select-style')?.value || '', // User-selected style
                tone: document.getElementById('select-tone')?.value || ''    // User-selected tone
            };

            var contentField = document.getElementById('post-content');
            if (contentField && contentField.value.trim() !== '') {
                data.existing_content = contentField.value.trim();
            }

            // Use passed evaluation data, or fallback to global store, or null
            var evaluationDataForBackend = passedEvaluationData || window.evaluationDataStore || null;

            if (evaluationDataForBackend) {
                data.evaluation_data = evaluationDataForBackend;
                // Optionally, override style/tone from UI with evaluation data if preferred for content generation
                // data.style = evaluationDataForBackend.audience_level || data.style; // Example
                // data.tone = evaluationDataForBackend.tone || data.tone;             // Example
                console.log("Generating content with evaluation data:", evaluationDataForBackend);
            } else {
                console.log("Generating content without specific evaluation data (will use UI settings).");
            }
            
            var xhr = new XMLHttpRequest();
            xhr.open('POST', ajaxurl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');

            xhr.onload = function () {
                if (xhr.status >= 200 && xhr.status < 300) {
                    try {
                        var response = JSON.parse(xhr.responseText);
                        if (response.success && response.data.content) {
                            var contentTextarea = document.getElementById('post-content');
                            var newContent = response.data.content;
                            
                            contentTextarea.value = newContent;
                            contentTextarea.style.height = 'auto';
                            contentTextarea.style.height = (contentTextarea.scrollHeight) + 'px';
                            resolvePromise(evaluationDataForBackend); // Resolve with the eval data used/passed
                        } else {
                            alert('Error generating content: ' + (response.data.message || response.data || 'Unknown error'));
                            rejectPromise(new Error(response.data.message || response.data || 'Error generating content'));
                        }
                    } catch (e) {
                        alert('Invalid response from server when generating content.');
                        rejectPromise(e);
                    }
                } else {
                    alert('Content request failed. Status: ' + xhr.status);
                    rejectPromise(new Error('Content request failed. Status: ' + xhr.status));
                }
                generateContentBtn.disabled = false;
                generateContentBtn.textContent = originalButtonText; // Use stored original text
            };

            xhr.onerror = function () {
                alert('Network error occurred. Please try again.');
                generateContentBtn.disabled = false;
                generateContentBtn.textContent = originalButtonText; // Use stored original text
                rejectPromise(new Error('Network error'));
            };
 
            // The 'prompt' parameter is no longer needed here as it's constructed server-side.
            xhr.send('action=aig_generate_content&model=' + encodeURIComponent(document.getElementById('language-model-select')?.value || 'gpt-4o') +
                '&data=' + encodeURIComponent(JSON.stringify(data)));
        });
    };

    if (generateContentBtn) {
        generateContentBtn.addEventListener('click', function (event) {
            event.preventDefault();
            if (typeof window.generateContent === 'function') {
                generateContentBtn.disabled = true;
                var originalText = generateContentBtn.textContent;
                generateContentBtn.textContent = 'Generating...';

                var runningGeneration = generateContentBtn.closest('.section-content').querySelector('.running-generation');
                if (runningGeneration) runningGeneration.style.display = 'block';

                window.generateContent().then(() => {
                    generateContentBtn.disabled = false;
                    generateContentBtn.textContent = originalText;
                    if (runningGeneration) runningGeneration.style.display = 'none';
                }).catch((error) => {
                    alert('Error generating content: ' + error.message);
                    generateContentBtn.disabled = false;
                    generateContentBtn.textContent = originalText;
                    if (runningGeneration) runningGeneration.style.display = 'none';
                });
            } else {
                alert('Generate content function is not available.');
            }
        });
    }
});
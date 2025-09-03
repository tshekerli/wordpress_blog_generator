document.addEventListener("DOMContentLoaded", function () {
  var generateTitleBtn = document.getElementById("aig-generate-title-btn");
  // Ensure evaluationDataStore is accessible, typically set by generateSections or generateAll
  // If not using generateAll, generateSections should set window.evaluationDataStore

  function replacePlaceholders(template, values) {
    const allPlaceholders = [
        'TOPIC', 'TITLE', 'LANGUAGE', 'WRITING_STYLE', 'WRITING_TONE',
        'SECTIONS',
        'INTENT', 'AUDIENCE', 'AUDIENCE_LEVEL',
        'KEY_ASPECTS', 'SUGGESTED_TITLES'
    ];
    const regex = new RegExp(`{(${allPlaceholders.join('|')})}`, 'g');
    return template.replace(regex, function (match, p1) {
        const key = p1.toUpperCase(); // Ensure consistency
        if (Array.isArray(values[key])) {
            if (key === 'SUGGESTED_TITLES') return values[key].join('\n - ');
            if (key === 'KEY_ASPECTS') return values[key].join(', ');
            return values[key].join(', '); // Default for other arrays
        }
        return values[key] !== undefined ? values[key] : match;
    });
  }

  window.generateTitle = function (passedEvaluationData = null) {
    return new Promise(function (resolvePromise, rejectPromise) {
      var model = document.getElementById("language-model-select")?.value || "gpt-4o";
      var originalKeyword = document.getElementById('topic-message')?.value || '';
      var selectedLanguage = document.getElementById('select-language')?.value || '';
      var sectionsString = document.getElementById("post-section")?.value || "";
      var currentTitle = document.getElementById("post-title")?.value || "";
      var selectedStyle = document.getElementById('select-style')?.value || '';
      var selectedTone = document.getElementById('select-tone')?.value || '';
      
      var originalButtonText = ""; // Defined here for broader scope

      if (!originalKeyword && !sectionsString) {
          alert('Please enter a subject or generate sections first to provide context for the title.');
          if (generateTitleBtn) generateTitleBtn.disabled = false; // Enable button on early exit
          rejectPromise(new Error('No context for title generation.'));
          return;
      }
      
      if (generateTitleBtn) {
        generateTitleBtn.disabled = true;
        originalButtonText = generateTitleBtn.textContent; // Assign here
        generateTitleBtn.textContent = "Generating title...";
      }

      // Inner function to handle the actual title generation AJAX call
      function proceedWithTitleGeneration(evalData) {
        if (generateTitleBtn) generateTitleBtn.textContent = "Generating title..."; // Update status

        var titleTemplateRaw = document.getElementById("prompt-title-template")?.value || "";
        var placeholders = {
            TOPIC: originalKeyword,
            SECTIONS: sectionsString,
            TITLE: currentTitle,
            LANGUAGE: selectedLanguage,
            WRITING_STYLE: selectedStyle,
            WRITING_TONE: selectedTone
        };
        if (evalData) {
            placeholders.INTENT = evalData.intent;
            placeholders.AUDIENCE = evalData.audience;
            placeholders.AUDIENCE_LEVEL = evalData.audience_level;
            placeholders.KEY_ASPECTS = evalData.key_aspects;
            placeholders.SUGGESTED_TITLES = evalData.suggested_title_ideas;
        }
        var titlePrompt = replacePlaceholders(titleTemplateRaw, placeholders);

        var xhr = new XMLHttpRequest();
        xhr.open("POST", ajaxurl, true);
        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded; charset=UTF-8");

        xhr.onload = function () {
            if (xhr.status >= 200 && xhr.status < 300) {
                try {
                    var response = JSON.parse(xhr.responseText);
                    if (response.success && response.data.title) {
                        document.getElementById("post-title").value = response.data.title;
                        setTimeout(function () {
                            var elem = document.getElementById("post-title-box");
                            if (elem) {
                                window.scrollTo({ top: elem.offsetTop - 25, behavior: "smooth" });
                            }
                        }, 300);
                        resolvePromise(evalData || passedEvaluationData || window.evaluationDataStore);
                    } else {
                        alert("Error generating title: " + (response.data || "Unknown error"));
                        rejectPromise(new Error(response.data || "Error generating title"));
                    }
                } catch (e) {
                    alert("Invalid response from server when generating title.");
                    rejectPromise(e);
                }
            } else {
                alert("Title request failed. Status: " + xhr.status);
                rejectPromise(new Error("Title request failed. Status: " + xhr.status));
            }
            if (generateTitleBtn) {
                generateTitleBtn.disabled = false;
                generateTitleBtn.textContent = originalButtonText;
            }
        };
        xhr.onerror = function () {
            alert('Network error during title generation.');
            if (generateTitleBtn) {
                generateTitleBtn.disabled = false;
                generateTitleBtn.textContent = originalButtonText;
            }
            rejectPromise(new Error('Network error during title generation.'));
        };
        
        var params = new URLSearchParams();
        params.append('action', 'aig_generate_title');
        params.append('model', model);
        params.append('original_keyword', originalKeyword);
        params.append('language', selectedLanguage);
        params.append('sections_string', sectionsString);
        params.append('style', selectedStyle); // Pass user selected style
        params.append('tone', selectedTone);   // Pass user selected tone
        if (evalData) {
            params.append('evaluation_data', JSON.stringify(evalData));
        }
        params.append('prompt', titlePrompt);

        var titleField = document.getElementById('post-title');
        if (titleField && titleField.value.trim() !== '') {
            params.append('existing_content', titleField.value.trim());
        }
        xhr.send(params.toString());
      } // End of proceedWithTitleGeneration

      // Logic to decide whether to evaluate keyword or use existing data
      if (passedEvaluationData) {
        console.log("Using passed evaluation data for title.");
        proceedWithTitleGeneration(passedEvaluationData);
      } else if (window.evaluationDataStore) {
        console.log("Using stored evaluation data (from window.evaluationDataStore) for title generation.");
        proceedWithTitleGeneration(window.evaluationDataStore);
      } else {
        if (!originalKeyword) { // Should have been caught earlier, but as a safeguard
            alert('Please enter a subject for evaluation.');
            if (generateTitleBtn) {
                generateTitleBtn.disabled = false;
                generateTitleBtn.textContent = originalButtonText;
            }
            rejectPromise(new Error('Subject is empty for evaluation.'));
            return;
        }
        if (generateTitleBtn) generateTitleBtn.textContent = "Evaluating for Title...";
        var evalXhr = new XMLHttpRequest();
        evalXhr.open('POST', ajaxurl, true);
        evalXhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
        evalXhr.onload = function() {
            if (evalXhr.status >= 200 && evalXhr.status < 300) {
                try {
                    var evalResponse = JSON.parse(evalXhr.responseText);
                    if (evalResponse.success) {
                        window.evaluationDataStore = evalResponse.data; // Store globally
                        proceedWithTitleGeneration(evalResponse.data);
                    } else {
                        alert('Error evaluating keyword for title: ' + (evalResponse.data || 'Unknown error'));
                        rejectPromise(new Error(evalResponse.data || 'Error evaluating for title'));
                    }
                } catch (e) {
                    alert('Invalid response from server during keyword evaluation for title.');
                    rejectPromise(e);
                }
            } else {
                alert('Keyword evaluation for title request failed. Status: ' + evalXhr.status);
                rejectPromise(new Error('Keyword evaluation for title request failed.'));
            }
            // Reset button state only if not proceeding to title generation
            if (!(evalXhr.status >= 200 && evalXhr.status < 300 && JSON.parse(evalXhr.responseText).success)) {
                 if (generateTitleBtn) {
                    generateTitleBtn.disabled = false;
                    generateTitleBtn.textContent = originalButtonText;
                }
            }
        };
        evalXhr.onerror = function() {
            alert('Network error during keyword evaluation for title.');
            if (generateTitleBtn) {
                generateTitleBtn.disabled = false;
                generateTitleBtn.textContent = originalButtonText;
            }
            rejectPromise(new Error('Network error during keyword evaluation for title.'));
        };
        evalXhr.send('action=aig_evaluate_keyword&keyword=' + encodeURIComponent(originalKeyword) +
                       '&language=' + encodeURIComponent(selectedLanguage) +
                       '&model=' + encodeURIComponent(model));
      }
    });
  }; // End of window.generateTitle

  if (generateTitleBtn) {
    generateTitleBtn.addEventListener("click", function (event) {
      event.preventDefault();
      window.generateTitle().catch((error) => {
        console.error("Title generation process failed:", error.message);
        // Button state is reset inside generateTitle's specific error handlers
      });
    });
  }
});
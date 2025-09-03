document.addEventListener("DOMContentLoaded", function () {
  var generateAllBtn = document.getElementById("aig-generate-all-btn");
  if (generateAllBtn) {
    generateAllBtn.addEventListener("click", function (event) {
      event.preventDefault();
      
      // This replacePlaceholders might not be strictly needed here if all prompt formatting
      // is now delegated to individual JS files, but kept for consistency or future use.
      function replacePlaceholders(template, values) {
        const allPlaceholders = [
            'TOPIC', 'TITLE', 'LANGUAGE', 'WRITING_STYLE', 'WRITING_TONE',
            'SECTIONS', 'PARAGRAPHS_COUNT', 'EXCERPT', 'CONTENT',
            'SECTIONS_COUNT', 'INTENT', 'AUDIENCE', 'AUDIENCE_LEVEL',
            'KEY_ASPECTS', 'SUGGESTED_SECTIONS', 'SUGGESTED_TITLES'
        ];
        const regex = new RegExp(`{(${allPlaceholders.join('|')})}`, 'g');
        return template.replace(regex, function (match, p1) {
            const key = p1.toUpperCase();
            if (Array.isArray(values[key])) {
                if (key === 'SUGGESTED_SECTIONS') return values[key].join('\\n## ');
                if (key === 'SUGGESTED_TITLES') return values[key].join('\\n - ');
                return values[key].join(', ');
            }
            return values[key] !== undefined ? values[key] : match;
        });
      }

      var model = document.getElementById("language-model-select")?.value || "gpt-4o";
      var originalKeyword = document.getElementById('topic-message')?.value || '';
      var selectedLanguage = document.getElementById('select-language')?.value || '';

      if (!originalKeyword) {
          alert('Please enter a subject to generate all content.');
          return;
      }

      generateAllBtn.disabled = true;
      var originalButtonText = generateAllBtn.textContent;
      var currentStep = 0;
      var totalSteps = 5; // Evaluate, Sections, Title, Content, Excerpt
      var progressBar = document.querySelector('#aig-generate-all-btn ~ .running-generation .progress-bar');
      var runningGenerationDiv = document.querySelector('#aig-generate-all-btn ~ .running-generation');
      if(runningGenerationDiv) runningGenerationDiv.style.display = 'block';


      function updateProgress(stepMessage) {
          currentStep++;
          var percentage = (currentStep / totalSteps) * 100;
          if (progressBar) progressBar.style.width = percentage + '%';
          generateAllBtn.textContent = stepMessage + ` (${currentStep}/${totalSteps})`;
      }
      
      // Start the chain
      updateProgress("Evaluating Keyword...");
      var evaluationXhr = new XMLHttpRequest();
      evaluationXhr.open('POST', ajaxurl, true);
      evaluationXhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
      evaluationXhr.onload = function() {
          if (evaluationXhr.status >= 200 && evaluationXhr.status < 300) {
              try {
                  var evalResponse = JSON.parse(evaluationXhr.responseText);
                  if (evalResponse.success) {
                      var evaluationData = evalResponse.data;
                      window.evaluationDataStore = evaluationData; // Make it globally available for other modules if they need it standalone
                      console.log("Global Evaluation Successful:", evaluationData);

                      // Chain to generateSections
                      updateProgress("Generating Sections...");
                      if (typeof window.generateSections === "function") {
                          window.generateSections(evaluationData) // Pass evaluationData
                              .then(updatedEvalDataFromSections => { // generateSections now resolves with eval data
                                  evaluationData = updatedEvalDataFromSections || evaluationData; // Prefer updated if available
                                  updateProgress("Generating Title...");
                                  if (typeof window.generateTitle === "function") {
                                      return window.generateTitle(evaluationData); // Pass evaluationData
                                  }
                                  return Promise.reject(new Error("generateTitle function not found."));
                              })
                              .then(updatedEvalDataFromTitle => {
                                  evaluationData = updatedEvalDataFromTitle || evaluationData;
                                  updateProgress("Generating Content...");
                                  if (typeof window.generateContent === "function") {
                                      // generateContent needs to be adapted to accept evaluationData if it's to use it.
                                      // For now, we assume it picks up necessary fields from DOM or its own data construction.
                                      // We'll pass it in the data payload for the backend.
                                      return window.generateContent(evaluationData); // Pass evaluationData
                                  }
                                  return Promise.reject(new Error("generateContent function not found."));
                              })
                              .then(contentData => { // Assuming generateContent resolves if successful
                                  updateProgress("Generating Excerpt...");
                                  // Similar to generateContent, ensure generateExcerpt can use evaluationData if needed.
                                  // Or ensure its AJAX call includes it in the payload.
                                  if (typeof window.generateExcerpt === "function") {
                                     return window.generateExcerpt(evaluationData); // Pass evaluationData
                                  }
                                  return Promise.reject(new Error("generateExcerpt function not found."));
                              })
                              .then(() => {
                                  updateProgress("Generating Tags...");
                                  if (typeof window.generateTags === "function") {
                                     return window.generateTags(evaluationData); // Pass evaluationData
                                  }
                                  return Promise.reject(new Error("generateTags function not found."));
                              })
                              .then(() => {
                                  updateProgress("Generating FAQ...");
                                  if (typeof window.generateFaq === "function") {
                                     return window.generateFaq(evaluationData); // Pass evaluationData
                                  }
                                  return Promise.reject(new Error("generateFaq function not found."));
                              })
                              .then(() => {
                                  generateAllBtn.textContent = "All Generated!";
                                  setTimeout(() => {
                                      generateAllBtn.disabled = false;
                                      generateAllBtn.textContent = originalButtonText;
                                      if(runningGenerationDiv) runningGenerationDiv.style.display = 'none';
                                      if(progressBar) progressBar.style.width = '0%';
                                      window.scrollTo({ top: 0, behavior: "smooth" });
                                  }, 2000);
                              })
                              .catch(error => {
                                  console.error("Error in generation chain:", error);
                                  alert("Error during 'Generate All': " + error.message);
                                  generateAllBtn.disabled = false;
                                  generateAllBtn.textContent = originalButtonText;
                                  if(runningGenerationDiv) runningGenerationDiv.style.display = 'none';
                                  if(progressBar) progressBar.style.width = '0%';
                              });
                      } else {
                          throw new Error("generateSections function is not available.");
                      }
                  } else {
                      throw new Error('Keyword evaluation failed: ' + (evalResponse.data || "Unknown error"));
                  }
              } catch (e) {
                  console.error("Error processing evaluation response:", e);
                  alert("Error processing evaluation response: " + e.message);
                  generateAllBtn.disabled = false;
                  generateAllBtn.textContent = originalButtonText;
                  if(runningGenerationDiv) runningGenerationDiv.style.display = 'none';
                  if(progressBar) progressBar.style.width = '0%';
              }
          } else {
              alert('Keyword evaluation request failed. Status: ' + evaluationXhr.status);
              generateAllBtn.disabled = false;
              generateAllBtn.textContent = originalButtonText;
              if(runningGenerationDiv) runningGenerationDiv.style.display = 'none';
              if(progressBar) progressBar.style.width = '0%';
          }
      };
      evaluationXhr.onerror = function() {
          alert('Network error during keyword evaluation.');
          generateAllBtn.disabled = false;
          generateAllBtn.textContent = originalButtonText;
          if(runningGenerationDiv) runningGenerationDiv.style.display = 'none';
          if(progressBar) progressBar.style.width = '0%';
      };
      evaluationXhr.send('action=aig_evaluate_keyword&keyword=' + encodeURIComponent(originalKeyword) +
                         '&language=' + encodeURIComponent(selectedLanguage) +
                         '&model=' + encodeURIComponent(model));
    });
  }
});

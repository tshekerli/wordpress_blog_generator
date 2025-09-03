document.addEventListener('DOMContentLoaded', function () {
    // Script for Create Post button
    const createPostBtn = document.querySelector('.aig-button-create-post');
    if (createPostBtn) {
        createPostBtn.addEventListener('click', function(event) {
            event.preventDefault();
            var createPostBtnElement = this; // Renamed to avoid conflict
            createPostBtnElement.disabled = true;
            var originalText = createPostBtnElement.textContent;
            createPostBtnElement.textContent = 'Creating...';

            var progressUI = document.createElement('div');
            progressUI.className = 'running-generation';
            progressUI.innerHTML = `
                <div class="running-generation-loader">
                    <div class="running-generation-sub-title">
                        Creating post...
                        <span class="running-generation-count">00:00</span>
                    </div>
                    <div class="progress-bar-box">
                        <span class="progress-bar" role="progressbar" style="width: 0;"></span>
                    </div>
                </div>
                <button class="ai-buddy-button outline button-abort">Cancel</button>
            `;
            createPostBtnElement.parentNode.insertBefore(progressUI, createPostBtnElement.nextSibling);

            var data = {
                title: document.getElementById('post-title')?.value || '',
                content: document.getElementById('post-content')?.value || '',
                excerpt: document.getElementById('post-excerpt')?.value || '',
                tags: document.getElementById('post-tags')?.value || '',
                faq: document.getElementById('post-faq')?.value || ''
            };

            var xhr = new XMLHttpRequest();
            xhr.open('POST', ajaxurl, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');

            xhr.onload = function() {
                createPostBtnElement.disabled = false;
                createPostBtnElement.textContent = originalText;
                progressUI.remove();

                if (xhr.status >= 200 && xhr.status < 300) {
                    try {
                        var response = JSON.parse(xhr.responseText);
                        if (response.success) {
                            alert('Post created successfully!');
                            if (response.data.edit_url) {
                                window.open(response.data.edit_url, '_blank');
                            }
                        } else {
                            alert('Error: ' + (response.data || 'Unknown error'));
                        }
                    } catch (e) {
                        alert('Invalid response from server.');
                    }
                } else {
                    alert('Request failed. Status: ' + xhr.status);
                }
            };

            xhr.onerror = function() {
                createPostBtnElement.disabled = false;
                createPostBtnElement.textContent = originalText;
                progressUI.remove();
                alert('Network error occurred. Please try again.');
            };

            var params = 'action=aig_create_post&' + Object.entries(data)
                .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
                .join('&');
            xhr.send(params);

            // Handle cancel button
            progressUI.querySelector('.button-abort').addEventListener('click', function() {
                xhr.abort();
                createPostBtnElement.disabled = false;
                createPostBtnElement.textContent = originalText;
                progressUI.remove();
            });
        });
    }

    // Script for Try Sample, Generate Sections, Generate All button input listener
    document.querySelectorAll('.aig-button-try-sample').forEach(function (button) {
        button.addEventListener('click', function () {
            var sampleText = 'Study Abroad';
            var subjectTextarea = document.getElementById('topic-message');
            if (subjectTextarea) {
                subjectTextarea.value = sampleText;
                var generateAllBtn = document.getElementById('aig-generate-all-btn');
                if (generateAllBtn) {
                    generateAllBtn.disabled = false;
                }
                // window.updateSectionsTemplate = updateSectionsTemplate; // Defined later
            }

            var titleInput = document.getElementById('post-title');
            var generateSectionsBtn = document.querySelector('.aig-button-generate-sections');
            if (titleInput && generateSectionsBtn) {
                titleInput.addEventListener('input', function () {
                    generateSectionsBtn.disabled = titleInput.value.trim() === '';
                });
            }

            if (generateSectionsBtn) {
                generateSectionsBtn.addEventListener('click', function (event) {
                    event.preventDefault();
                    var data = {
                        subject: document.getElementById('topic-message')?.value || '',
                        title: document.getElementById('post-title')?.value || '',
                        section_count: document.getElementById('count-post-section')?.value || 1,
                        language: document.getElementById('select-language')?.value || '',
                        style: document.getElementById('select-style')?.value || '',
                        tone: document.getElementById('select-tone')?.value || ''
                    };

                    var sectionsField = document.getElementById('post-section');
                    if (sectionsField && sectionsField.value.trim() !== '') {
                        data.existing_content = sectionsField.value.trim();
                    }

                    var model = document.getElementById('language-model-select')?.value || 'gpt-4.1-2025-04-14';

                    generateSectionsBtn.disabled = true;
                    var originalText = generateSectionsBtn.textContent;
                    generateSectionsBtn.textContent = 'Generating...';

                    var runningGeneration = generateSectionsBtn.closest('.section-content').querySelector('.running-generation');
                    if (runningGeneration) runningGeneration.style.display = 'block';

                    var xhr = new XMLHttpRequest();
                    xhr.open('POST', ajaxurl, true);
                    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');

                    xhr.onload = function () {
                        generateSectionsBtn.disabled = false;
                        generateSectionsBtn.textContent = originalText;
                        if (runningGeneration) runningGeneration.style.display = 'none';

                        if (xhr.status >= 200 && xhr.status < 300) {
                            try {
                                var response = JSON.parse(xhr.responseText);
                                if (response.success && response.data.sections) {
                                    var sectionsTextarea = document.getElementById('post-section');
                                    var sections = response.data.sections;
                                    var formattedSections = sections.split('\n')
                                        .filter(line => line.trim().length > 0)
                                        .map(line => line.startsWith('##') ? line : '### ' + line)
                                        .join('\n');
                                    sectionsTextarea.value = formattedSections;
                                    sectionsTextarea.style.height = 'auto';
                                    sectionsTextarea.style.height = (sectionsTextarea.scrollHeight) + 'px';

                                    sectionsTextarea.disabled = false;

                                    var contentBtn = document.querySelector('.aig-button-generate-content');
                                    if (contentBtn) contentBtn.disabled = false;

                                    var contentTextarea = document.getElementById('post-content');
                                    if (contentTextarea) contentTextarea.disabled = false;

                                    setTimeout(function () {
                                        document.getElementById('post-content-box').scrollIntoView({ behavior: 'smooth', block: 'center' });
                                    }, 300);
                                } else {
                                    alert('Error: ' + (response.data || 'Unknown error'));
                                }
                            } catch (e) {
                                alert('Invalid response from server.');
                            }
                        } else {
                            alert('Request failed. Status: ' + xhr.status);
                        }
                    };

                    xhr.timeout = 30000;
                    xhr.ontimeout = function () {
                        generateSectionsBtn.disabled = false;
                        generateSectionsBtn.textContent = originalText;
                        if (runningGeneration) runningGeneration.style.display = 'none';
                        alert('Request timed out. Please try again.');
                    };
                    xhr.onerror = function () {
                        generateSectionsBtn.disabled = false;
                        generateSectionsBtn.textContent = originalText;
                        if (runningGeneration) runningGeneration.style.display = 'none';
                        alert('Network error occurred. Please try again.');
                    };

                    var rawTemplate = document.getElementById('prompt-section-template')?.value || '';
                    console.log('Raw sections template:', rawTemplate);
                    if (typeof updateSectionsTemplate === 'function') updateSectionsTemplate(); // Ensure it's defined
                    var processedTemplate = document.getElementById('prompt-section-template')?.value || '';
                    
                    if (processedTemplate.includes('{')) {
                        var missingFields = processedTemplate.match(/{([^}]+)}/g) || [];
                        console.warn('Missing template fields:', missingFields);
                        alert('Please fill in these required fields: ' + missingFields.join(', ').replace(/{|}/g, ''));
                        generateSectionsBtn.disabled = false;
                        generateSectionsBtn.textContent = originalText;
                        if (runningGeneration) runningGeneration.style.display = 'none';
                        return;
                    }

                    var params = 'action=aig_generate_sections&model=' + encodeURIComponent(model) + '&data=' + encodeURIComponent(JSON.stringify(data)) + '&prompt=' + encodeURIComponent(processedTemplate);
                    xhr.send(params);
                });
            }
        });
    });

    var subjectTextarea = document.getElementById('topic-message');
    var generateAllBtn = document.getElementById('aig-generate-all-btn');
    if (subjectTextarea && generateAllBtn) {
        subjectTextarea.addEventListener('input', function () {
            generateAllBtn.disabled = subjectTextarea.value.trim() === '';
        });
    }

    // Script for Reset button
    var resetBtn = document.querySelector('.aig-button-reset');
    if (resetBtn) {
        resetBtn.addEventListener('click', function (event) {
            event.preventDefault();
            var fieldsToClear = [
                'topic-message',
                'post-title',
                'post-section',
                'post-content',
                'post-excerpt',
                'select-language',
                'select-style',
                'select-tone'
            ];
            var defaultSelectedIndices = {
                'select-language': 8,
                'select-style': 0,
                'select-tone': 0
            };
            fieldsToClear.forEach(function (id) {
                var el = document.getElementById(id);
                if (el) {
                    if (el.tagName.toLowerCase() === 'select') {
                        if (defaultSelectedIndices.hasOwnProperty(id)) {
                            el.selectedIndex = defaultSelectedIndices[id];
                        } else {
                            el.selectedIndex = 0;
                        }
                        if (typeof jQuery !== 'undefined' && jQuery(el).hasClass('select2-hidden-accessible')) {
                            jQuery(el).val(el.options[el.selectedIndex].value).trigger('change.select2');
                        }
                        console.log('Reset: ' + id + ' selectedIndex=' + el.selectedIndex + ' value=' + el.value);
                    } else {
                        el.value = '';
                    }
                }
            });
            const promptTitleTemplateEl = document.getElementById('prompt-title-template');
            if (promptTitleTemplateEl) {
                 promptTitleTemplateEl.value = 'Write a title for an article about "{TOPIC}" in {LANGUAGE}. Style: {WRITING_STYLE}. Tone: {WRITING_TONE}.  No additional word, no additional remark, no additional answer. Just respond with that has been asked of you.';
            }
            if (typeof updateTitleTemplate === 'function') updateTitleTemplate(); // Ensure it's defined
            if (generateAllBtn) {
                generateAllBtn.disabled = true;
            }
        });
    }

    // Script for Sidebar display
    const sidebar = document.getElementById('sidebari');
    if (sidebar) {
        sidebar.style.display = 'flex';
        sidebar.style.flexDirection = 'column';
        sidebar.style.flexGrow = '1';
    } else {
        console.warn('Sidebar element not found');
    }

    // Template update functions and their listeners
    function updateTitleTemplate() {
        const topic = document.getElementById('topic-message')?.value || '{TOPIC}';
        const language = document.getElementById('select-language')?.value || '{LANGUAGE}';
        const style = document.getElementById('select-style')?.value || '{WRITING_STYLE}';
        const tone = document.getElementById('select-tone')?.value || '{WRITING_TONE}';

        const template = `Write a title for an article about "${topic}" in ${language}. Style: ${style}. Tone: ${tone}. No additional word, no additional remark, no additional answer. Just respond with that has been asked of you.`;
        const promptTitleTemplateEl = document.getElementById('prompt-title-template');
        if (promptTitleTemplateEl) promptTitleTemplateEl.value = template;
    }
    window.updateTitleTemplate = updateTitleTemplate; // Make global if needed elsewhere

    ['topic-message', 'select-language', 'select-style', 'select-tone'].forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.addEventListener('change', updateTitleTemplate);
            element.addEventListener('input', updateTitleTemplate);
        }
    });

    let originalTemplatesModal = { // Renamed to avoid conflict with other originalTemplates
        title: '',
        sections: '',
        content: '',
        excerpt: '',
        faq: '',
        tags: ''
    };

    const promptsButton = document.getElementById('prompts-button');
    if (promptsButton) {
        promptsButton.addEventListener('click', function () {
            const promptTitleTemplateEl = document.getElementById('prompt-title-template');
            const promptSectionTemplateEl = document.getElementById('prompt-section-template');
            const promptContentTemplateEl = document.getElementById('prompt-content-template');
            const promptExcerptTemplateEl = document.getElementById('prompt-excerpt-template');
            const promptFaqTemplateEl = document.getElementById('prompt-faq-template');
            const promptTagsTemplateEl = document.getElementById('prompt-tags-template');


            if (promptTitleTemplateEl) originalTemplatesModal.title = promptTitleTemplateEl.value;
            if (promptSectionTemplateEl) originalTemplatesModal.sections = promptSectionTemplateEl.value;
            if (promptContentTemplateEl) originalTemplatesModal.content = promptContentTemplateEl.value;
            if (promptExcerptTemplateEl) originalTemplatesModal.excerpt = promptExcerptTemplateEl.value;
            if (promptFaqTemplateEl) originalTemplatesModal.faq = promptFaqTemplateEl.value;
            if (promptTagsTemplateEl) originalTemplatesModal.tags = promptTagsTemplateEl.value;


            if (typeof updateTitleTemplate === 'function') updateTitleTemplate();
            if (typeof updateSectionsTemplate === 'function') updateSectionsTemplate();
            if (typeof updateContentTemplate === 'function') updateContentTemplate();
            if (typeof updateExcerptTemplate === 'function') updateExcerptTemplate();
            if (typeof updateFaqTemplate === 'function') updateFaqTemplate();
            if (typeof updateTagsTemplate === 'function') updateTagsTemplate();
        });
    }


    function updateSectionsTemplate() {
        const sectionsCount = document.getElementById('count-post-section')?.value || '{SECTIONS_COUNT}';
        const topic = document.getElementById('topic-message')?.value || '{TOPIC}';
        const language = document.getElementById('select-language')?.value || '{LANGUAGE}';
        const style = document.getElementById('select-style')?.value || '{WRITING_STYLE}';
        const tone = document.getElementById('select-tone')?.value || '{WRITING_TONE}';

        const template = `Write ${sectionsCount} consecutive headings for an article about "${topic}", in ${language}. Style: ${style}. Tone: ${tone}. Use Markdown for the headings (## ).No additional word, no additional remark, no additional answer. Just respond with that has been asked of you.`;
        const promptSectionTemplateEl = document.getElementById('prompt-section-template');
        if (promptSectionTemplateEl) promptSectionTemplateEl.value = template;
    }
    window.updateSectionsTemplate = updateSectionsTemplate;

    ['count-post-section', 'topic-message', 'select-language', 'select-style', 'select-tone'].forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.addEventListener('change', updateSectionsTemplate);
            element.addEventListener('input', updateSectionsTemplate);
        }
    });

    function updateContentTemplate() {
        const title = document.getElementById('post-title')?.value || '{TITLE}';
        const language = document.getElementById('select-language')?.value || '{LANGUAGE}';
        const sections = document.getElementById('post-section')?.value || '{SECTIONS}';
        const paragraphsCount = document.getElementById('count-post-content')?.value || '{PARAGRAPHS_COUNT}';
        const style = document.getElementById('select-style')?.value || '{WRITING_STYLE}';
        const tone = document.getElementById('select-tone')?.value || '{WRITING_TONE}';

        const template = `Write an article about "${title}" in ${language}. The article is organized by the following headings: ${sections}. Write ${paragraphsCount} paragraphs for each heading separately. Each paragraph needs to be short and price. 3-4 sentences at max.  Use Markdown for formatting. Add an introduction by \"===INTRO: \" and a conclusion by \"===OUTRO: \".  Content needs to have a table in HTML FORMAT. Don't use ---- for table. Generate table inside html code instead.   Style: ${style}. Tone: ${tone}.`;
        const promptContentTemplateEl = document.getElementById('prompt-content-template');
        if (promptContentTemplateEl) promptContentTemplateEl.value = template;
    }
    window.updateContentTemplate = updateContentTemplate;

    ['post-title', 'select-language', 'post-section', 'count-post-content', 'select-style', 'select-tone'].forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.addEventListener('change', updateContentTemplate);
            element.addEventListener('input', updateContentTemplate);
        }
    });

    function escapeForPrompt(text) {
        if (!text) return '';
        let escaped = text.replace(/\\/g, '\\\\').replace(/`/g, '\\`').replace(/\n/g, '\\n').replace(/"/g, '\\"');
        if (/\s/.test(escaped)) {
            escaped = `"${escaped}"`;
        }
        return escaped;
    }

    function updateFaqTemplate() {
        const title = escapeForPrompt(document.getElementById('post-title')?.value) || '{TITLE}';
        const content = escapeForPrompt(document.getElementById('post-content')?.value) || '{CONTENT}';
        const sections = escapeForPrompt(document.getElementById('post-section')?.value) || '{SECTIONS}';
        const excerpt = escapeForPrompt(document.getElementById('post-excerpt')?.value) || '{EXCERPT}';
        const language = escapeForPrompt(document.getElementById('select-language')?.value) || '{LANGUAGE}';
        const style = escapeForPrompt(document.getElementById('select-style')?.value) || '{WRITING_STYLE}';
        const tone = escapeForPrompt(document.getElementById('select-tone')?.value) || '{WRITING_TONE}';

        const template = `Generate faq questions and answers for a blog post with these details: Title: ${title}, Content: ${content}, Sections: ${sections}, Excerpt: ${excerpt}, Language: ${language}, Style: ${style}, Tone: ${tone}. Generate minimum 10 questions based on the context and return just them using the logic of first line q next line a. No additional remarks.`;
        const promptFaqTemplateEl = document.getElementById('prompt-faq-template');
        if (promptFaqTemplateEl) promptFaqTemplateEl.value = template;
    }
    updateFaqTemplate(); // Initial call
    window.updateFaqTemplate = updateFaqTemplate;

    ['post-title', 'post-content', 'post-section', 'post-excerpt', 'select-language', 'select-style', 'select-tone'].forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.addEventListener('change', updateFaqTemplate);
            element.addEventListener('input', updateFaqTemplate);
        }
    });

    const contentTextareaForFaq = document.getElementById('post-content'); // Renamed to avoid conflict
    const faqBtn = document.querySelector('.aig-button-generate-faq');
    if (contentTextareaForFaq && faqBtn) {
        contentTextareaForFaq.addEventListener('input', function() {
            console.log('Content textarea changed, value:', this.value);
            faqBtn.disabled = false;
            console.log('FAQ button disabled:', faqBtn.disabled);
        });
        console.log('Initial content value:', contentTextareaForFaq.value);
        faqBtn.disabled = false;
        console.log('Initial FAQ button disabled:', faqBtn.disabled);
    }

    function updateExcerptTemplate() {
        const title = document.getElementById('post-title')?.value || '{TITLE}';
        const language = document.getElementById('select-language')?.value || '{LANGUAGE}';
        const style = document.getElementById('select-style')?.value || '{WRITING_STYLE}';
        const tone = document.getElementById('select-tone')?.value || '{WRITING_TONE}';
        const content = document.getElementById('post-content')?.value || '{CONTENT}';

        const template = `Write an SEO optimized excerpt for an article "${title}" in ${language}. Style: ${style}. Tone: ${tone}. Current Content of Article: ${content}. The excerpt should be related to title and content. Must be between 120 and 160 characters.No additional word, no additional remark, no additional answer. Just respond with that has been asked of you.`;
        const promptExcerptTemplateEl = document.getElementById('prompt-excerpt-template');
        if (promptExcerptTemplateEl) promptExcerptTemplateEl.value = template;
    }
    window.updateExcerptTemplate = updateExcerptTemplate;

    ['post-title', 'select-language', 'select-style', 'select-tone', 'post-content'].forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.addEventListener('change', updateExcerptTemplate);
            element.addEventListener('input', updateExcerptTemplate);
        }
    });

    function updateTagsTemplate() {
        const title = document.getElementById('post-title')?.value || '{TITLE}';
        // const content = document.getElementById('post-content')?.value || '{CONTENT}'; // Not used in original template
        // const sections = document.getElementById('post-section')?.value || '{SECTIONS}'; // Not used
        // const excerpt = document.getElementById('post-excerpt')?.value || '{EXCERPT}'; // Not used
        const language = document.getElementById('select-language')?.value || '{LANGUAGE}';
        const style = document.getElementById('select-style')?.value || '{WRITING_STYLE}';
        const tone = document.getElementById('select-tone')?.value || '{WRITING_TONE}';

        const template = `Generate SEO-optimized tags for a blog post with these details: Title: "${title}", Language: ${language}, Style: ${style}, Tone: ${tone}. Generate 15-30 relevant tags, each tag should be 1-3 words. Format as comma-separated list. No additional remarks.`;
        const promptTagsTemplateEl = document.getElementById('prompt-tags-template');
        if (promptTagsTemplateEl) promptTagsTemplateEl.value = template;
    }
    window.updateTagsTemplate = updateTagsTemplate;

    ['post-title', 'post-content', 'post-section', 'post-excerpt', 'select-language', 'select-style', 'select-tone'].forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.addEventListener('change', updateTagsTemplate);
            element.addEventListener('input', updateTagsTemplate);
        }
    });


    // Prompts Modal Logic
    const promptsBtnModal = document.getElementById('prompts-button'); // Renamed to avoid conflict
    const promptsModal = document.getElementById('prompts-modal');
    const modalOverlay = document.getElementById('prompts-modal-overlay');
    const cancelBtnsModal = document.querySelectorAll('.button-model-params-close:first-child, .modal-close'); // Renamed
    const applyBtnModal = document.querySelector('.button-model-params-close:last-child'); // Renamed

    let originalTemplatesForModal = { // This is the one for the modal's cancel functionality
        title: '',
        sections: '',
        content: '',
        excerpt: '',
        faq: '',
        tags: ''
    };

    if (promptsBtnModal && promptsModal && modalOverlay) {
        try {
            sessionStorage.removeItem('aig_title_template');
            sessionStorage.removeItem('aig_sections_template');
            sessionStorage.removeItem('aig_content_template');
            sessionStorage.removeItem('aig_excerpt_template');
            sessionStorage.removeItem('aig_faq_template');
            sessionStorage.removeItem('aig_tags_template');
        } catch (e) {
            console.warn('Could not clear templates from sessionStorage', e);
        }

        promptsBtnModal.addEventListener('click', function () {
            try {
                const savedTitleTemplate = sessionStorage.getItem('aig_title_template');
                const savedSectionsTemplate = sessionStorage.getItem('aig_sections_template');
                const savedContentTemplate = sessionStorage.getItem('aig_content_template');
                const savedExcerptTemplate = sessionStorage.getItem('aig_excerpt_template');
                const savedFaqTemplate = sessionStorage.getItem('aig_faq_template');
                const savedTagsTemplate = sessionStorage.getItem('aig_tags_template');

                const promptTitleTemplateEl = document.getElementById('prompt-title-template');
                const promptSectionTemplateEl = document.getElementById('prompt-section-template');
                const promptContentTemplateEl = document.getElementById('prompt-content-template');
                const promptExcerptTemplateEl = document.getElementById('prompt-excerpt-template');
                const promptFaqTemplateEl = document.getElementById('prompt-faq-template');
                const promptTagsTemplateEl = document.getElementById('prompt-tags-template');

                if (promptTitleTemplateEl && savedTitleTemplate) promptTitleTemplateEl.value = savedTitleTemplate;
                if (promptSectionTemplateEl && savedSectionsTemplate) promptSectionTemplateEl.value = savedSectionsTemplate;
                if (promptContentTemplateEl && savedContentTemplate) promptContentTemplateEl.value = savedContentTemplate;
                if (promptExcerptTemplateEl && savedExcerptTemplate) promptExcerptTemplateEl.value = savedExcerptTemplate;
                if (promptFaqTemplateEl && savedFaqTemplate) promptFaqTemplateEl.value = savedFaqTemplate;
                if (promptTagsTemplateEl && savedTagsTemplate) promptTagsTemplateEl.value = savedTagsTemplate;

            } catch (e) {
                console.warn('Could not load templates from localStorage', e);
            }

            const promptTitleTemplateEl = document.getElementById('prompt-title-template');
            const promptSectionTemplateEl = document.getElementById('prompt-section-template');
            const promptContentTemplateEl = document.getElementById('prompt-content-template');
            const promptExcerptTemplateEl = document.getElementById('prompt-excerpt-template');
            const promptFaqTemplateEl = document.getElementById('prompt-faq-template');
            const promptTagsTemplateEl = document.getElementById('prompt-tags-template');

            if (promptTitleTemplateEl) originalTemplatesForModal.title = promptTitleTemplateEl.value;
            if (promptSectionTemplateEl) originalTemplatesForModal.sections = promptSectionTemplateEl.value;
            if (promptContentTemplateEl) originalTemplatesForModal.content = promptContentTemplateEl.value;
            if (promptExcerptTemplateEl) originalTemplatesForModal.excerpt = promptExcerptTemplateEl.value;
            if (promptFaqTemplateEl) originalTemplatesForModal.faq = promptFaqTemplateEl.value;
            if (promptTagsTemplateEl) originalTemplatesForModal.tags = promptTagsTemplateEl.value;


            modalOverlay.style.display = 'block';
            promptsModal.style.display = 'block';
            document.body.style.overflow = 'hidden';
            setTimeout(() => {
                modalOverlay.classList.add('active');
                promptsModal.classList.add('active');
            }, 10);
        });

        function closeModalAndRestore() {
            const promptTitleTemplateEl = document.getElementById('prompt-title-template');
            const promptSectionTemplateEl = document.getElementById('prompt-section-template');
            const promptContentTemplateEl = document.getElementById('prompt-content-template');
            const promptExcerptTemplateEl = document.getElementById('prompt-excerpt-template');
            const promptFaqTemplateEl = document.getElementById('prompt-faq-template');
            const promptTagsTemplateEl = document.getElementById('prompt-tags-template');

            if (promptTitleTemplateEl) promptTitleTemplateEl.value = originalTemplatesForModal.title;
            if (promptSectionTemplateEl) promptSectionTemplateEl.value = originalTemplatesForModal.sections;
            if (promptContentTemplateEl) promptContentTemplateEl.value = originalTemplatesForModal.content;
            if (promptExcerptTemplateEl) promptExcerptTemplateEl.value = originalTemplatesForModal.excerpt;
            if (promptFaqTemplateEl) promptFaqTemplateEl.value = originalTemplatesForModal.faq;
            if (promptTagsTemplateEl) promptTagsTemplateEl.value = originalTemplatesForModal.tags;


            modalOverlay.classList.remove('active');
            promptsModal.classList.remove('active');
            setTimeout(() => {
                modalOverlay.style.display = 'none';
                promptsModal.style.display = 'none';
                document.body.style.overflow = '';
            }, 300);
        }

        function closeModalOnly() {
            modalOverlay.classList.remove('active');
            promptsModal.classList.remove('active');
            setTimeout(() => {
                modalOverlay.style.display = 'none';
                promptsModal.style.display = 'none';
                document.body.style.overflow = '';
            }, 300);
        }


        cancelBtnsModal.forEach(btn => {
            btn.addEventListener('click', closeModalAndRestore);
        });

        if (applyBtnModal) {
            applyBtnModal.addEventListener('click', function () {
                const promptTitleTemplateEl = document.getElementById('prompt-title-template');
                const promptSectionTemplateEl = document.getElementById('prompt-section-template');
                const promptContentTemplateEl = document.getElementById('prompt-content-template');
                const promptExcerptTemplateEl = document.getElementById('prompt-excerpt-template');
                const promptFaqTemplateEl = document.getElementById('prompt-faq-template');
                const promptTagsTemplateEl = document.getElementById('prompt-tags-template');

                if (promptTitleTemplateEl) originalTemplatesForModal.title = promptTitleTemplateEl.value;
                if (promptSectionTemplateEl) originalTemplatesForModal.sections = promptSectionTemplateEl.value;
                if (promptContentTemplateEl) originalTemplatesForModal.content = promptContentTemplateEl.value;
                if (promptExcerptTemplateEl) originalTemplatesForModal.excerpt = promptExcerptTemplateEl.value;
                if (promptFaqTemplateEl) originalTemplatesForModal.faq = promptFaqTemplateEl.value;
                if (promptTagsTemplateEl) originalTemplatesForModal.tags = promptTagsTemplateEl.value;


                // Persist to sessionStorage on Apply
                try {
                    sessionStorage.setItem('aig_title_template', originalTemplatesForModal.title);
                    sessionStorage.setItem('aig_sections_template', originalTemplatesForModal.sections);
                    sessionStorage.setItem('aig_content_template', originalTemplatesForModal.content);
                    sessionStorage.setItem('aig_excerpt_template', originalTemplatesForModal.excerpt);
                    sessionStorage.setItem('aig_faq_template', originalTemplatesForModal.faq);
                    sessionStorage.setItem('aig_tags_template', originalTemplatesForModal.tags);
                } catch (e) {
                    console.warn('Could not save templates to sessionStorage', e);
                }

                closeModalOnly();
            });
        }

        modalOverlay.addEventListener('click', function (e) {
            if (e.target === modalOverlay) {
                closeModalAndRestore();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' &&
                promptsModal.classList.contains('active')) {
                closeModalAndRestore();
            }
        });
    }
});
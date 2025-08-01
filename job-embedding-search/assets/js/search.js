jQuery(document).ready(function($) {
	

    const searchInput = document.querySelector('input[name="query"]');
    
    // Only proceed if we found the input
    if (!searchInput) return;
	
const prompts = [
    "Find ledige overlægestillinger indenfor ....",
    "Er der vikariater i Norge?",
    "En uklassificeret stilling som yngre læge tæt på ... ",
    "Vis stillinger med fleksible arbejdstider"
];
let promptIndex = 0;
let typewriter;
let rotationActive = true;

function rotatePlaceholder() {
    if (!rotationActive) return;

    const fullText = prompts[promptIndex];
    let charIndex = 0;

    typewriter = setInterval(() => {
        searchInput.placeholder = fullText.substring(0, charIndex++) + (charIndex % 2 ? '|' : ''); // Blinking cursor effect
        if (charIndex > fullText.length) {
            clearInterval(typewriter);
            setTimeout(() => {
                if (!rotationActive) return;
                promptIndex = (promptIndex + 1) % prompts.length;
                rotatePlaceholder();
            }, 2500);
        }
    }, 50);
}

// Initialize rotation
rotatePlaceholder();

// Input focus handling
searchInput.addEventListener("focus", function() {
    rotationActive = false;
    clearInterval(typewriter);
    this.placeholder = "Søg efter lægestillinger..."; // Static placeholder when focused
});

    
	
    $('.jes-search-form').on('submit', function(e) {
        e.preventDefault();
        const form = $(this);
        const query = form.find('input[name="query"]').val();
        const resultsContainer = $('.jes-results-container');
        
        // Show loading state
        resultsContainer.html(`
            <div class="jes-loading">
                <div class="jes-loading-spinner"></div>
                <p>Søger efter lægejobs...</p>
            </div>
        `);
        
        form.find('button[type="submit"]').prop('disabled', true);

       $.post(jes_ajax.ajax_url, {
    action: 'jes_search',
    query: query,
    nonce: jes_ajax.nonce,
    limit: 5  // <–– antal jobs på denne linje
}, function(response) {
            if (response.success) {
               // Header disabled
let html = ''; // Don’t insert header
                
                // Add all jobs at once
// Add all jobs at once

html += response.data.jobs.map(job => `

                    <div class="jes-result ${job.is_featured ? 'featured-job' : ''}">
                        <h3><a href="${job.permalink}">${job.title}</a></h3>
                        
          <ul class="job-description-list">
            <li class="job-desc">${job.description}</li>
        </ul>
                        
           ${(job.company || job.location || job.categories) ? `
  <p class="job-meta-line">
    ${job.company ? `<strong>${job.company}</strong>` : ''}
    ${(job.company && job.location) ? ' – ' : ''}
    ${job.location || ''}
    ${((job.company || job.location) && job.categories) ? ' – ' : ''}
    ${job.categories || ''}
  </p>` : ''}

						
                        <div class="job-footer">
                          
                           <center> <a href="${job.permalink}" class="view-job">Se jobbet</a></center>
                        </div>
                    </div>
                `).join('');
    html += `<div style="text-align:center; margin-top: 20px;">
            <a href="https://nytlaegejob.dk/find-a-job/"><button class="jes-more-button">Se flere jobs</button></a>
         </div>`;
         
 let intro = response.data.intro || "Her er nogle relevante jobopslag:";
html = `<p class="jes-intro">${intro}</p>` + html;        
resultsContainer.html(html);            
                resultsContainer.html(html);
                
            } else {
                resultsContainer.html(`<div class="jes-error">${response.data.message}</div>`);
            }
            
            form.find('button[type="submit"]').prop('disabled', false).text('Søg');
            
        }).fail(function() {
            resultsContainer.html(`<div class="jes-error">Network error. Please try again.</div>`);
            form.find('button[type="submit"]').prop('disabled', false).text('Søg');
        });
    });
});
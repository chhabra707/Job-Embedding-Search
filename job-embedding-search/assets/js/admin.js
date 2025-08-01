jQuery(document).ready(function($) {
    var batchProcessing = false;
    var totalJobs = 0;
    
    // Start batch process
    $('#jes-start-batch').on('click', function(e) {
        e.preventDefault();
        console.log('Start batch button clicked');
        startBatchProcessing();
    });
    
    // Pause batch process
    $('#jes-pause-batch').on('click', function(e) {
        e.preventDefault();
        console.log('Pause batch button clicked');
        pauseBatchProcessing();
    });
    
    function startBatchProcessing() {
        console.log('Starting batch processing...');
        $('#jes-start-batch').prop('disabled', true);
        $('#jes-batch-status').text('Initializing...');
        
        $.ajax({
            url: jes_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'jes_start_batch',
                nonce: jes_admin.nonce
            },
            success: function(response) {
                console.log('Start batch response:', response);
                if (response.success) {
                    totalJobs = response.data.total_jobs;
                    console.log('Total jobs to process:', totalJobs);
                    
                    $('#jes-processed-count').text('0');
                    $('#jes-failed-count').text('0');
                    $('#jes-remaining-count').text(totalJobs);
                    $('#jes-batch-status').text('Processing...');
                    $('#jes-pause-batch').prop('disabled', false);
                    batchProcessing = true;
                    
                    // Reset progress bar
                    $('.jes-progress').css('width', '0%');
                    console.log('Progress bar reset to 0%');
                    processNextBatch();
                } else {
                    console.error('Start batch error:', response.data.message);
                    $('#jes-batch-status').text('Error: ' + response.data.message);
                }
            },
            error: function(xhr) {
                console.error('Start batch AJAX error:', xhr.responseJSON?.data?.message || 'Unknown error');
                $('#jes-batch-status').text('Error: ' + xhr.responseJSON?.data?.message || 'Unknown error');
            },
            complete: function() {
                $('#jes-start-batch').prop('disabled', false);
            }
        });
    }
    
    function processNextBatch() {
        if (!batchProcessing) {
            console.log('Batch processing paused, skipping next batch');
            return;
        }
        
        console.log('Processing next batch...');
        $.ajax({
            url: jes_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'jes_process_batch',
                nonce: jes_admin.nonce
            },
            success: function(response) {
                console.log('Process batch response:', response);
                if (response.success) {
                    // Update counters
                    var processed = parseInt($('#jes-processed-count').text()) + response.data.processed;
                    var failed = parseInt($('#jes-failed-count').text()) + response.data.failed;
                    var remaining = response.data.remaining;
                    
                    console.log('Counters - Processed:', processed, 'Failed:', failed, 'Remaining:', remaining);
                    
                    $('#jes-processed-count').text(processed);
                    $('#jes-failed-count').text(failed);
                    $('#jes-remaining-count').text(remaining);
                    
                    // Update progress bar
                    var completed = processed + failed;
                    var percent = Math.min(100, (completed / totalJobs) * 100);
                    console.log('Progress calculation:', completed + '/' + totalJobs + ' = ' + percent + '%');
                    
                    $('.jes-progress').css('width', percent + '%');
                    console.log('Progress bar set to:', percent + '%');
                    
                    if (response.data.completed) {
                        console.log('Batch processing completed!');
                        batchComplete();
                    } else {
                        console.log('Scheduling next batch in 500ms');
                        setTimeout(processNextBatch, 500);
                    }
                } else {
                    console.error('Process batch error:', response.data.message);
                    $('#jes-batch-status').text('Error: ' + response.data.message);
                    batchProcessing = false;
                }
            },
            error: function(xhr) {
                console.error('Process batch AJAX error:', xhr.responseJSON?.data?.message || 'Unknown error');
                $('#jes-batch-status').text('Error: ' + xhr.responseJSON?.data?.message || 'Unknown error');
                batchProcessing = false;
            }
        });
    }
    
    function pauseBatchProcessing() {
        console.log('Pausing batch processing');
        batchProcessing = false;
        $('#jes-pause-batch').prop('disabled', true);
        $('#jes-batch-status').text('Paused');
    }
    
    function batchComplete() {
        console.log('Batch processing complete');
        batchProcessing = false;
        $('#jes-pause-batch').prop('disabled', true);
        $('#jes-batch-status').text('Completed!');
        $('.jes-progress').css('width', '100%');
    }
});
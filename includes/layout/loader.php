<!-- Page Loader -->
<div id="page-loader" class="loader-wrapper">
    <div class="loader-content">
        <div class="loader-circle circle-1"></div>
        <div class="loader-circle circle-2"></div>
        <div class="loader-brand"></div>
    </div>
</div>

<style>
    /* Scope everything to #page-loader to avoid collisions */
    #page-loader {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: #F8FAFC;
        z-index: 99999;
        display: flex;
        justify-content: center;
        align-items: center;
        transition: opacity 0.5s ease, visibility 0.5s ease;
    }

    #page-loader.hidden {
        opacity: 0;
        visibility: hidden;
    }

    #page-loader .loader-content {
        position: relative;
        width: 80px;
        height: 80px;
    }

    #page-loader .loader-circle {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        border-radius: 50%;
        border: 3px solid transparent;
        box-sizing: border-box;
    }

    #page-loader .circle-1 {
        width: 100%;
        height: 100%;
        border-top-color: #4A90E2;
        border-bottom-color: #4A90E2;
        animation: spin 1.5s linear infinite;
    }

    #page-loader .circle-2 {
        width: 70%;
        height: 70%;
        border-left-color: #FF8F70;
        border-right-color: #FF8F70;
        animation: spin-reverse 1.2s linear infinite;
    }

    #page-loader .loader-brand {
        position: absolute;
        /* Container is 80px, Icon is 32px. (80-32)/2 = 24px. */
        top: 24px !important;
        left: 24px !important;
        z-index: 10;
        width: 32px !important;
        height: 32px !important;
        margin: 0 !important;
        padding: 0 !important;
        
        /* Nuclear Option: Background Image */
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16'%3E%3Cpath fill='%236B9BD1' d='M7.657 6.247c.11-.33.576-.33.686 0l.645 1.937a2.89 2.89 0 0 0 1.829 1.828l1.936.645c.33.11.33.576 0 .686l-1.937.645a2.89 2.89 0 0 0-1.828 1.829l-.645 1.936a.361.361 0 0 1-.686 0l-.645-1.937a2.89 2.89 0 0 0-1.828-1.828l-1.937-.645a.361.361 0 0 1 0-.686l1.937-.645a2.89 2.89 0 0 0 1.828-1.828l.645-1.937zM3.794 1.148a.217.217 0 0 1 .412 0l.387 1.162c.173.518.579.924 1.097 1.097l1.162.387a.217.217 0 0 1 0 .412l-1.162.387A1.734 1.734 0 0 0 4.593 5.69l-.387 1.162a.217.217 0 0 1-.412 0L3.407 5.69A1.734 1.734 0 0 0 2.31 4.593l-1.162-.387a.217.217 0 0 1 0-.412l1.162-.387A1.734 1.734 0 0 0 3.407 2.31l.387-1.162zM10.863.099a.145.145 0 0 1 .274 0l.258.774c.115.346.386.617.732.732l.774.258a.145.145 0 0 1 0 .274l-.774.258a1.156 1.156 0 0 0-.732.732l-.258.774a.145.145 0 0 1-.274 0l-.258-.774a1.156 1.156 0 0 0-.732-.732L9.1 2.137a.145.145 0 0 1 0-.274l.774-.258c.346-.115.617-.386.732-.732L10.863.1z'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: center;
        background-size: contain;
        
        animation: pulse 2s ease-in-out infinite;
    }
    
    /* Removed SVG rule as it is no longer used */

    @keyframes spin {
        0% { transform: translate(-50%, -50%) rotate(0deg); }
        100% { transform: translate(-50%, -50%) rotate(360deg); }
    }

    @keyframes spin-reverse {
        0% { transform: translate(-50%, -50%) rotate(0deg); }
        100% { transform: translate(-50%, -50%) rotate(-360deg); }
    }

    @keyframes pulse {
        0% { transform: scale(0.95); opacity: 0.7; }
        50% { transform: scale(1.1); opacity: 1; }
        100% { transform: scale(0.95); opacity: 0.7; }
    }
</style>

<script>
    window.addEventListener('load', function() {
        const loader = document.getElementById('page-loader');
        if (loader && !window.MANUAL_LOADER_HIDE) {
            // Minimal delay to ensure smooth transition even on fast loads
            setTimeout(function() {
                loader.classList.add('hidden');
                // Remove from DOM after transition to free resources
                setTimeout(function() {
                    loader.remove();
                }, 500);
            }, 300);
        }
    });
</script>

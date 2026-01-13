(function() {
  // Default to the local version.
  var path = '../libs/jquery/jquery.js';
  // Get any jquery=___ param from the query string.
  var jqversion = location.search.match(/[?&]jquery=(.*?)(?=&|$)/);
  // If a version was specified, use that version from code.jquery.com.
  if (jqversion) {
    if (/^[0-9.]+$/.test(jqversion[1])) {
      path = 'http://code.jquery.com/jquery-' + jqversion[1] + '.js';
    }
  }
  var script = document.createElement('script');
  script.src = path;
  document.head.appendChild(script);
}());

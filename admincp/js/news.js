(function () {
    'use strict';
    var search = document.getElementById('news-library-search');
    if (!search) return;
    var articles = Array.from(document.querySelectorAll('[data-news-article]'));
    var empty = document.getElementById('news-search-empty');
    search.addEventListener('input', function () {
        var term = search.value.trim().toLowerCase();
        var visible = 0;
        articles.forEach(function (article) {
            var copy = article.querySelector('.news-article-copy');
            article.hidden = term !== '' && copy.textContent.toLowerCase().indexOf(term) === -1;
            if (!article.hidden) visible++;
        });
        empty.hidden = visible > 0 || articles.length === 0;
    });
}());

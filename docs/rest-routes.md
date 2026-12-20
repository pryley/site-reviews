# REST Routes

## Public

| Route | Method | What it does |
|---|---|---|
| `site-reviews/v1/categories` | GET | list the review categories |
| `site-reviews/v1/categories/{id}` | GET | read a review category |
| `site-reviews/v1/premium/install` | POST | install Site Reviews Premium; called by the store with a token that the site issued |
| `site-reviews/v1/render/reviews` | GET | the HTML of a page of reviews, for the pagination of a list of reviews |
| `site-reviews/v1/render/reviews/{id}` | GET | the HTML of one review, for the modal of a review |
| `site-reviews/v1/submissions` | POST | submit a review form |

## Admin

| Route | Method | What it does |
|---|---|---|
| `site-reviews/v1/categories` | POST | create a review category |
| `site-reviews/v1/categories/{id}` | DELETE | delete a review category |
| `site-reviews/v1/categories/{id}` | POST, PUT, PATCH | update a review category |
| `site-reviews/v1/plugin/console` | GET, DELETE | read or clear the Console log |
| `site-reviews/v1/plugin/console/level` | PUT | set the log level of the Console |
| `site-reviews/v1/plugin/emails/{email}/test` | POST | send a test of the notification or verification email |
| `site-reviews/v1/plugin/feedback` | POST | send the feedback of the deactivation dialog |
| `site-reviews/v1/plugin/ip-address` | GET | detect the header that holds the IP address of a visitor |
| `site-reviews/v1/plugin/ip-address/proxy` | PUT | save the detected proxy header |
| `site-reviews/v1/plugin/migrations` | POST | run the migrations of the plugin |
| `site-reviews/v1/plugin/notices/{key}` | DELETE, PUT | dismiss or snooze a notice |
| `site-reviews/v1/plugin/permissions` | PUT | repair the permissions of the user roles |
| `site-reviews/v1/plugin/rollback` | POST | roll back the plugin to an earlier version |
| `site-reviews/v1/plugin/system-info` | GET | the System Info report |
| `site-reviews/v1/plugin/tables/{table}/engine` | PUT | convert a database table to InnoDB |
| `site-reviews/v1/premium/connect` | POST | start the install of Site Reviews Premium from the store |
| `site-reviews/v1/premium/license` | POST, DELETE | verify or deactivate a license key |
| `site-reviews/v1/reviews` | GET | list reviews |
| `site-reviews/v1/reviews` | POST | create a review |
| `site-reviews/v1/reviews/counts` | POST | recalculate the review counts of the assigned pages, categories and users |
| `site-reviews/v1/reviews/import` | POST | import reviews from a CSV file |
| `site-reviews/v1/reviews/locations` | POST, DELETE | look up or remove the locations of reviews |
| `site-reviews/v1/reviews/relations` | DELETE | remove the assignments of reviews to pages, categories and users that no longer exist |
| `site-reviews/v1/reviews/{id}` | DELETE | trash or delete a review |
| `site-reviews/v1/reviews/{id}` | GET | read a review |
| `site-reviews/v1/reviews/{id}` | POST, PUT, PATCH | update a review |
| `site-reviews/v1/reviews/{id}/pinned` | PUT | pin or unpin a review |
| `site-reviews/v1/reviews/{id}/revisions` | GET | list the revisions of a review |
| `site-reviews/v1/reviews/{id}/revisions/{id}` | GET, DELETE | read or delete a revision |
| `site-reviews/v1/reviews/{id}/status` | PUT | approve or unapprove a review |
| `site-reviews/v1/reviews/{id}/verification-requests` | POST | send the verification email of a review |
| `site-reviews/v1/reviews/{id}/verified` | PUT | verify or unverify a review |
| `site-reviews/v1/search/assigned-posts` | GET | search the pages that reviews are assigned to |
| `site-reviews/v1/search/assigned-users` | GET | search the users that reviews are assigned to |
| `site-reviews/v1/search/posts` | GET | search the pages of the site |
| `site-reviews/v1/search/strings` | GET | search the text of the plugin, for the Strings settings |
| `site-reviews/v1/search/users` | GET | search the users of the site |
| `site-reviews/v1/shortcodes/{shortcode}/options/{option}` | GET | the choices of a shortcode option, for the controls of a block or page builder element |
| `site-reviews/v1/summary` | GET | the rating summary of the reviews that match the request |
| `site-reviews/v1/summary/rating` | GET | the average rating and the number of reviews that match the request |

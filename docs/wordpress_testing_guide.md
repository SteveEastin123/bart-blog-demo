# Ehrman Blog Testing Guide

**Ehrman Blog Discovery 1.0.0** | Database schema **1.16.0** | Revised December 28, 2026

## 1. Prepare the sandbox

**Use only a private test site (sandbox). Never run these tests on the live blog.** This guide covers 35 checks. The development team prepares the site, publishers test their workflows and the site owner reviews the results.

### 1.1 Confirm the site is ready

1. Ask the developer for the sandbox address and release identifier. Confirm the site is backed up, uses the intended theme and extensions, and cannot send mail, feeds or subscriber notifications.
2. Confirm that installation and data verification passed. Ask whether the sandbox includes all original WordPress articles and whether linking passed. Keep the installation results before making test edits.
3. Ask the administrator to confirm the publishing defaults, Gold and Platinum tags, membership rules and public preview settings. Note who is authorized to read beyond a cutoff.
4. Confirm with the developer that AI charges are approved and OpenAI is configured (Developer Guide, section 5.2). You do not need the API key. Use only approved test content.
5. Confirm that the team has reviewed pending jobs, restarted the sandbox scheduler and enabled test edits.

**If AI testing is not approved or configured:** Run only checks that do not call OpenAI, such as Browse Topics and Keyword Search. Defer publishing tests and mark skipped tests **NT**.

### 1.2 Prepare accounts and materials

- **Staff:** Two Authors, an Editor and an Administrator. Use the Publisher Guide for help with the WordPress screens.
- **Readers:** Separate browser sessions for a signed-out visitor, a Gold member and a Platinum member. Do not use the administrator's preview to check reader access.
- **Content:** Test articles about the blog's subject matter, two images, a short video file, a supported video URL, a summary and a transcript. Metadata generation sends written content, including protected text and transcripts, to OpenAI.

### 1.3 Record each result

Mark **P** (pass), **F** (fail) or **NT** (not tested) beside each test ID. Record issues and reasons for skipped tests in section 6. Do not include passwords, API keys or private article text in your report.

**Stop immediately if a reader sees content they are not authorized to read.** Take the test post offline, notify the administrator and repeat the affected tests after the issue is fixed.

<!-- page -->

## 2. Search and staff access

Use the site navigation on desktop and phone. Use the actual menu links, whether the pages are at the site root or under a parent page. Imported links lead to the original blog. Do not make changes there.

For S4, have each Author publish one sandbox post using **Manual**. Note both titles and authors. No AI request is needed for this setup. If the sandbox lacks the original articles, mark S5 **NT** and record that linking and editing imported metadata were not tested.

| Test | What to do | Expected result |
| --- | --- | --- |
| S1. Browse Topics | Open **Browse Topics**. Select a subject area, category and topic with posts. Open an imported result. | The choices show related posts. An imported link opens the original blog URL, even after linking. |
| S2. Keyword Search | Type part of a known keyword. Select a suggestion with the keyboard, add another term and search. Try a single popular term for pagination. | Suggestions respond. The results reflect the terms. Moving to the next page preserves the search path and filters. |
| S3. Ask AI | With approval for charges, submit a question about a known article. Have a publisher review the results. | The form submits on the correct page and returns relevant articles without an API error. |
| S4. Staff access | As each Author and then the Editor, look for both titles in **Blog Search > Post Metadata**. Check the Blog Search menus. | Each Author sees only their own test post. The Editor sees both. Neither role sees administrator screens. |
| S5. Imported post | On a full sandbox, find a linked post in **Post Metadata**. Open **View**, then **Edit Metadata**. Select **Cancel Changes**. | The record matches the WordPress article. Canceling leaves the approved metadata intact. |

**Results (P / F / NT):** S1 ___ S2 ___ S3 ___ S4 ___ S5 ___

<!-- page -->

## 3. Adding a post

### 3.1 Drafting and proofreading

Use **Posts > Add Post**. Prefix each title with a test ID. Use the same draft for A1 through A7, handing it to the Editor for A5. Close the editor before another person opens the draft.

| Test | What to do | Expected result |
| --- | --- | --- |
| A1. New post | Ask an administrator to record the defaults in **Blog Search > Settings**. Sign in as an Author and open Add Post. | One editor and one set of publishing controls. Audience is **All Users** and Proofreading Status is **In Progress**. Metadata matches the site default. |
| A2. Draft | Enter a title, formatted paragraphs and a link. Select **Save Draft**, preview, close and reopen from **Posts > All Posts**. | Title, author, formatting and link persist. The draft is not public. No metadata is generated. |
| A3. Images | Insert an image with **Add Media**. Set a different **Featured Image**. Save, reopen, replace the featured image, then remove it. | The two images are independent. Changes survive saving. A featured image is optional. |
| A4. Settings | Open **Additional Settings**. Change a discussion setting on the draft. Save and reopen. Check any required theme and SEO panels. | The setting persists for this post. Required panels are available. Saving once does not duplicate changes. |
| A5. Proofreading | Close the draft as Author. As Editor, correct it, choose **Complete** and save. Check **All Posts**, then reopen the draft. | The correction and status persist. The original author is unchanged. The draft remains unpublished. Readers never see the status. |

**Results (P / F / NT):** A1 ___ A2 ___ A3 ___ A4 ___ A5 ___

<!-- page -->

### 3.2 Publishing and metadata

Continue with the proofread draft for A6 and A7. Use new test articles for A8 and A9. For A10, use a published sandbox article with approved metadata. These tests use paid AI requests.

| Test | What to do | Expected result |
| --- | --- | --- |
| A6. Manual | On the draft select **Manual** and publish. Select **Create Metadata**. Review the description, summary, topics and keywords. | The post publishes. Generation waits for the request and opens a proposal. Nothing is approved and no vector is created yet. |
| A7. Approval | Remove a suggestion and add an existing topic or keyword. Select **Approve and Add to Search**. Check **Blog Search > Post Metadata** and Keyword Search. | The approved terms persist. Status and Vector reach **Complete**. A retained search term finds the article. |
| A8. Automatic | Publish a new text article with **Automatic**. Check the Posts list and Post Metadata. Open another new post. | No manual approval is needed. Metadata and vector complete once. The per-post choice did not change the site default. |
| A9. Scheduling | Schedule one Automatic and one Manual text post a few minutes ahead. Check before and after the scheduled time with cron running. | Neither is public early. Both publish when due. Only Automatic generates metadata on publication. Manual waits for **Create Metadata**. |
| A10. Revision | Change a published article and save. Regenerate metadata, review the new proposal, then select **Approve Changes**. | The previous metadata remains active until approval. The approved revision replaces it without a duplicate search result. |

**Results (P / F / NT):** A6 ___ A7 ___ A8 ___ A9 ___ A10 ___

<!-- page -->

## 4. Video and transcripts

Use **Add Media**. Prepare a transcript with a distinctive test phrase. The plugin does not transcribe media. The **Audio/Video Transcript** field is not shown in the article, but its contents go to OpenAI during metadata generation.

| Test | What to do | Expected result |
| --- | --- | --- |
| V1. Upload and reuse | Upload the video using **Upload files**. Insert it, save a draft and preview it. Insert the same clip into a second draft from **Media Library**. | Both previews play the correct clip. The second draft reuses the existing upload. Saving and reopening preserves the video. |
| V2. Video URL | Write a paragraph, then use **Insert from URL** with an approved video provider. Save, preview and reopen the draft. | Text and video remain in the intended order. The player works on desktop and phone. Test a restricted provider link with an authorized viewer if used. |
| V3. No transcript, with text | Write a summary of the recording in the post. Leave the transcript empty. Publish with **Automatic**. | Readers see the summary and video. Metadata reflects the written summary. The metadata and vector complete without a transcript. |
| V4. Video only, Automatic | In a fresh post, insert only the video. Leave the transcript blank. Try to publish and then to schedule with **Automatic**. | Neither action succeeds. The editor requests text or a transcript. The video remains available for correction. No generation starts. |
| V5. Transcript only | On the V4 post, add a private transcript. Save the draft, reopen it and publish with **Automatic**. Inspect Post Metadata and the published post. | The transcript persists and informs metadata. The vector completes. The video plays. The transcript is not printed in the article. |
| V6. Video only, Manual | Insert only a video on a new post. Choose **Manual** and publish. Find the title in **Blog Search > Post Metadata**. | The video publishes. The record shows **Needs text**. No metadata or vector is generated from the video alone. |
| V7. Recover missing text | On V6 select **Add text**. Paste a transcript, save and select **Create Metadata**. Review and approve the proposal. | **Needs text** clears. The proposal waits for approval. The vector then completes. The same article remains published. |
| V8. Both sources | Publish a video with a public introduction and a private transcript. Use **Manual** to generate a proposal. Compare the proposal with both sources. | The proposal is consistent with the written material. Readers see the introduction and video, not the private transcript field. |

> **Privacy check:** View V5, V7 and V8 as a signed-out visitor and an authorized reader. Confirm that the distinctive transcript phrase does not appear in the article. Check playback with the site's video player.

**Results (P / F / NT):** V1 ___ V2 ___ V3 ___ V4 ___ V5 ___ V6 ___ V7 ___ V8 ___

<!-- page -->

## 5. Membership and public previews

### 5.1 Audience tags

**Audience** sets the membership tag. **Public Preview Cutoff** limits how much of an article readers can see. The site's membership rules determine access. A saved tag or shortcode alone does not prove access works.

Use **Manual** metadata and a fresh post for each test unless instructed otherwise. Check saved tags in **Posts > All Posts**. Open each sandbox article in the three reader sessions from section 1.2.

| Test | What to do | Expected result |
| --- | --- | --- |
| C1. Public post | Leave **All Users** selected. Change the word count but do not select **Insert Cutoff**. Publish and open the post in each session. | No Gold or Platinum tag or cutoff codes are added. All three readers see the full post. |
| C2. Gold | Publish with **Gold** and no cutoff. Check the saved tags and open the article in all three sessions. | Gold is the only membership tag. Gold and Platinum members can read the full post. Visitors cannot. |
| C3. Platinum | Publish with **Platinum** and no cutoff. Check the saved tags and repeat the reader checks. | Platinum is the only membership tag. Only the Platinum member can read the full post. |
| C4. Change audience | Save a new draft. In **Posts > All Posts > Quick Edit**, add an unrelated tag and select **Update**. Reopen the draft. Save and reopen after each choice: Gold, Platinum, All Users. | Each choice replaces the previous membership tag. All Users clears both. The unrelated tag remains throughout. |

**Results (P / F / NT):** C1 ___ C2 ___ C3 ___ C4 ___

> **If access is wrong:** Take the post offline if it exposes protected content. Record the test ID, reader type and what was visible. Ask the developer to check the configuration in section 5.3 of the Developer Guide.

<!-- page -->

### 5.2 Preview cutoffs and reader access

Use **Manual** metadata. Confirm the expected opening and closing shortcodes and rule ID with the administrator. Use the same draft for C5 through C8. Check the published sandbox posts as a visitor, a Gold member and a Platinum member.

| Test | What to do | Expected result |
| --- | --- | --- |
| C5. Paragraph cutoff | Use All Users and three paragraphs of 60 words each. Set 100 words, check **Finish the paragraph** and select **Insert Cutoff**. Save and reopen. | The configured opening codes follow word 120. One closing code follows the last paragraph. No text is lost. No membership tag is added. |
| C6. Exact cutoff | On C5 clear **Finish the paragraph**. Select **Update Cutoff**. Save, reopen and inspect the codes. | The opening moves after word 100. The format and rule ID match C5. Only one opening pair and one closing code remain. |
| C7. Remove and reinsert | On C6 select **Remove Cutoff**. Save and reopen. Insert a new cutoff at 80 words with the paragraph option off. | Removal restores the article without codes. Reinsertion places a single cutoff after word 80. Formatting and links remain intact. |
| C8. Reader view | Publish C7. Check the live sandbox article in each session. Compare the boundary and last sentence with the editor. | Visitors see the first 80 words and the membership prompt. Readers authorized by the partial rule see the entire post. No raw codes appear. |
| C9. Combined rules | Schedule a Platinum post with a cutoff and a video below it. Reopen before publication and check all sessions after it goes live. | Both the tag and codes persist. Visitors and Gold members cannot read the protected section or see its player. Platinum members can. |
| C10. Invalid cutoff | On a draft try a count larger than the article. Then try inserting a cutoff into text with existing manually entered protection codes. | The editor reports the problem without truncating the draft or inserting duplicate protection codes. |

**Results (P / F / NT):** C5 ___ C6 ___ C7 ___ C8 ___ C9 ___ C10 ___

<!-- page -->

### 5.3 Changes to existing cutoffs

**Use sandbox drafts only. Do not publish or schedule them.** These checks confirm that changing the audience or the site defaults does not silently change a cutoff already in the article.

#### Prepare a fresh draft for each test

1. Select **Manual** metadata and **Gold** audience. Enter at least 150 words of approved test text.
2. Set the cutoff to 100 words, clear **Finish the paragraph** and select **Insert Cutoff**. Save the draft and reopen it.
3. Record the opening shortcodes, rule ID, cutoff position and closing shortcode. Confirm that the Gold tag is present in **Posts > All Posts**.

#### Before changing site settings for C12

Ask an administrator to record the **Shortcode format** and **MemberPress Rule ID** under **Blog Search > Settings > Public Preview Cutoff**. Arrange a time when no one else is editing or publishing on the sandbox.

If the rule ID is locked, a second published partial rule is unavailable or you cannot isolate the change, leave the settings untouched. Mark C12 **NT** and record why in section 6.

| Test | What to do | Expected result |
| --- | --- | --- |
| C11. Change to All Users | On the first draft, change **Audience** from **Gold** to **All Users**. Save and reopen. Check the tags and compare the cutoff with your notes. | Neither Gold nor Platinum is assigned. The opening codes remain after word 100 with the same format and rule ID. The closing code and article text are unchanged. |
| C12. Change site defaults | After saving the second draft, have the administrator select the other shortcode format and a different published partial rule ID. Reload Settings to confirm both changes. Reopen the draft, set 80 words, leave **Finish the paragraph** off and select **Update Cutoff**. Save and reopen. | The opening codes move to word 80 but keep the draft's original format and rule ID. There is one opening pair and one closing code. The article text is unchanged. |

**Restore immediately after C12, even if the test fails.** Have the administrator restore both original settings and reload the page to confirm them before anyone resumes editing. If restoration fails, keep publishing paused and notify the developer.

**Results (P / F / NT):** C11 ___ C12 ___

<!-- page -->

## 6. Results and sign-off

### 6.1 Summarize the test run

| Test run | Details |
| --- | --- |
| Sandbox address | ______________________________________ |
| Release and date | ______________________________________ |
| Testers | ______________________________________ |
| Articles linked | Yes / No / Not tested (explain exceptions below) |
| Final results (35 total) | Pass: _____   Fail: _____   Not tested: _____ |

Keep the completed test pages with this record. Count each test once using its final result. Record any failures, skipped checks and retest outcomes below. Add a separate issue list if needed.

### 6.2 Document issues and exceptions

For each issue, record the test ID, post ID if applicable, account role, steps, expected and actual results, and outcome after correction. For an untested case, explain why it was skipped and who approved the exception.

| Test ID and post ID | Issue or exception, owner and outcome |
| --- | --- |
| __________________ | ______________________________________ |
| __________________ | ______________________________________ |
| __________________ | ______________________________________ |

### 6.3 Close the sandbox run

1. Resolve failures and repeat affected checks. Do not sign off while a reader can access content without authorization.
2. Cancel scheduled test posts, remove test content and restore changed settings. Keep the results private.
3. Give the results and exceptions to the site owner. Acceptance of the test run is not permission to deploy. The developer must still follow the production checks in section 7 of the Developer Guide.

**Site owner:** __________________________   **Date:** __________________

**Decision:** Accepted / Accepted with documented exceptions / Retest required

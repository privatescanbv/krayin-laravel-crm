using System;
using System.Text.RegularExpressions;
using System.Threading.Tasks;
using Microsoft.Playwright;
using Reqnroll;
using UiTests.Support;

namespace UiTests.Steps
{
    [Binding]
    public class LeadCreationSteps
    {
        private readonly BrowserDriver _driver;

        public LeadCreationSteps(BrowserDriver driver)
        {
            _driver = driver;
        }

        [Given("I open the lead create page")]
        public async Task GivenIOpenTheLeadCreatePage()
        {
            var url = $"{TestConfig.BaseUrl}/admin/leads/create";
            await _driver.Page.GotoAsync(url);
            await Assertions.Expect(_driver.Page).ToHaveURLAsync(new Regex(".*/admin/leads/create$"));
        }

        [When("I go to step 2 without selecting a person")]
        public async Task WhenIGoToStep2WithoutSelectingAPerson()
        {
            // Single-step form: just ensure the form is visible
            // Use Exact = true to avoid matching checkbox labels containing "lead gegevens"
            await Assertions.Expect(_driver.Page.GetByText("Lead gegevens", new() { Exact = true })).ToBeVisibleAsync();
        }

        [When(@"I select the first person suggestion for first name ""(.*)"" and last name ""(.*)""")]
        public async Task WhenISelectFirstPersonSuggestionForFirstAndLastName(string firstNameValue, string lastNameValue)
        {
            // Person suggestions on create use PersonSuggestionService and need last name
            // (and/or email/phone). Filling only first name yields no matches.
            var firstName = _driver.Page.Locator("input[name=first_name]");
            var lastName = _driver.Page.Locator("input[name=last_name]");

            if (await firstName.CountAsync() > 0)
            {
                await firstName.FillAsync(firstNameValue);
            }

            if (await lastName.CountAsync() > 0)
            {
                await lastName.FillAsync(lastNameValue);
                await lastName.BlurAsync();
            }

            // Wait for right-hand suggestions panel (debounce 300ms + suggest API)
            var suggestionsHeader = _driver.Page.GetByText("Mogelijke matches gevonden").First;
            await suggestionsHeader.WaitForAsync(new() { State = WaitForSelectorState.Visible, Timeout = 30000 });

            // Click first Koppelen
            var firstLinkButton = _driver.Page.Locator("button:has-text('Koppelen')").First;
            await firstLinkButton.ClickAsync();
        }

        [When("I go to step 2")]
        public async Task WhenIGoToStep2()
        {
            // Single-step: form should already be present
            // Use Exact = true to avoid matching checkbox labels containing "lead gegevens"
            await Assertions.Expect(_driver.Page.GetByText("Lead gegevens", new() { Exact = true })).ToBeVisibleAsync();
        }

        [When("I fill the required lead fields")]
        public async Task WhenIFillTheRequiredLeadFields()
        {
            // The form has required radios for metals, claustrophobia, allergies
            await _driver.Page.CheckAsync("input[name=metals][value='0']");
            await _driver.Page.CheckAsync("input[name=claustrophobia][value='0']");
            await _driver.Page.CheckAsync("input[name=allergies][value='0']");

            // Minimal: ensure a description is set to avoid empty issues.
            // Includes an apostrophe on purpose: json_encode() doesn't escape it,
            // which used to break single-quoted `:prop='@json($var)'` bindings.
            await _driver.Page.FillAsync("textarea[name=description]", "Automated test lead's description");

            // Required personal fields when no person selected in step 1
            // Ensure first and last name have values
            var firstName = _driver.Page.Locator("input[name=first_name]");
            var lastName = _driver.Page.Locator("input[name=last_name]");
            if (await firstName.CountAsync() > 0)
            {
                await firstName.FillAsync("Test");
            }
            if (await lastName.CountAsync() > 0)
            {
                await lastName.FillAsync("Lead");
            }

            // At least one contact: fill first email input if present
            var emailValueInput = _driver.Page.Locator("input[name^=emails][name$='[value]']").First;
            if (await emailValueInput.CountAsync() > 0)
            {
                await emailValueInput.FillAsync($"test+{Guid.NewGuid():N}@example.com");
            }
        }

        [When("I save the lead")]
        public async Task WhenISaveTheLead()
        {
            await _driver.Page.GetByRole(AriaRole.Button, new() { Name = "Opslaan" }).ClickAsync();
        }

        [Then("I should be redirected to the lead view page")]
        public async Task ThenIShouldBeRedirectedToLeadView()
        {
            // Saving redirects either straight to the lead view or first to the sync page
            // (the flow when a person was selected). Which of the two it is only becomes
            // visible once the POST has landed, so wait for either URL instead of sampling
            // the URL after a fixed delay: on a slow runner we were still on /create at
            // that point, missed the sync branch, and then timed out on the sync page.
            await _driver.Page.WaitForURLAsync(
                new Regex(".*/admin/leads/(view/\\d+|sync-lead-to-person/)"),
                new() { Timeout = 30000 });

            var currentUrl = _driver.Page.Url;
            Console.WriteLine($"[DEBUG] Current URL in ThenIShouldBeRedirectedToLeadView: {currentUrl}");

            if (currentUrl.Contains("/admin/leads/sync-lead-to-person/"))
            {
                Console.WriteLine("[DEBUG] Detected sync page, completing sync process");
                // Complete the sync process
                await CompleteLeadPersonSync();
            }

            // Expect url like /admin/leads/view/{id}
            await Assertions.Expect(_driver.Page).ToHaveURLAsync(new Regex(".*/admin/leads/view/\\d+$"), new() { Timeout = 30000 });
        }

        private async Task CompleteLeadPersonSync()
        {
            // Wait for the sync page to load
            await _driver.Page.WaitForSelectorAsync("#sync-lead-to-person-form", new() { Timeout = 10000 });
            
            // Debug: Log current page content
            var pageContent = await _driver.Page.ContentAsync();
            Console.WriteLine($"[DEBUG] Sync page loaded. URL: {_driver.Page.Url}");
            
            // Check if there are field differences that need to be resolved
            var hasFieldDifferences = await _driver.Page.Locator(".box-shadow table tbody tr").CountAsync() > 0;
            Console.WriteLine($"[DEBUG] Has field differences: {hasFieldDifferences}");
            
            if (hasFieldDifferences)
            {
                // If there are differences, we need to make choices
                // For simplicity, we'll choose the lead values (default behavior)
                // The form should already have the correct defaults selected
                
                // Submit the sync form
                Console.WriteLine("[DEBUG] Submitting sync form with differences");
                await _driver.Page.ClickAsync("button[type='submit']");
            }
            else
            {
                // If no differences, check if there's a button to proceed
                var proceedButton = _driver.Page.Locator("button:has-text('Gegevens overnemen'), button:has-text('Doorgaan'), a:has-text('Doorgaan')");
                var buttonCount = await proceedButton.CountAsync();
                Console.WriteLine($"[DEBUG] Proceed button count: {buttonCount}");
                
                if (buttonCount > 0)
                {
                    Console.WriteLine("[DEBUG] Clicking proceed button");
                    await proceedButton.ClickAsync();
                }
                else
                {
                    // Try to find any submit button
                    var submitButton = _driver.Page.Locator("button[type='submit']");
                    var submitCount = await submitButton.CountAsync();
                    Console.WriteLine($"[DEBUG] Submit button count: {submitCount}");
                    
                    if (submitCount > 0)
                    {
                        Console.WriteLine("[DEBUG] Clicking submit button");
                        await submitButton.ClickAsync();
                    }
                }
            }
            
            // Wait for the redirect to complete
            Console.WriteLine("[DEBUG] Waiting for redirect to complete");
            await _driver.Page.WaitForLoadStateAsync(LoadState.NetworkIdle);
            
            // Additional wait for any JavaScript redirects
            await Task.Delay(2000);
        }
    }
}

